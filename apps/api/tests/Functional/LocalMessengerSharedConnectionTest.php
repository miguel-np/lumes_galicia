<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Message\Command\ScoreReportCommand;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection as MessengerConnection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Yaml\Yaml;

final class LocalMessengerSharedConnectionTest extends IsolatedWebTestCase
{
    #[DataProvider('laterQueues')]
    public function testIdleSharedConnectionReceivesLaterMessagePromptly(string $destination): void
    {
        static::createClient();
        $registry = static::getContainer()->get(ManagerRegistry::class);
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $factory = new DoctrineTransportFactory($registry);
        $serializer = new PhpSerializer();
        $transports = [];
        foreach (['scoring_high_priority', 'scoring_standard', 'post_publication_watcher'] as $queue) {
            $transport = $factory->createTransport('doctrine://default', $this->devTransportOptions($queue), $serializer);
            $transports[$queue] = $transport;
        }
        // The worker has seen each queue empty, then checked it again. With
        // LISTEN/NOTIFY each receiver now listens on the same DBAL connection.
        foreach ([1, 2] as $_) {
            foreach ($transports as $transport) {
                self::assertSame([], iterator_to_array($transport->get()));
            }
        }

        $connection = static::entityManager()->getConnection();
        $senderConnection = DriverManager::getConnection($connection->getParams());

        try {
            // Simulate the independent HTTP process committing the new report.
            $sender = new DoctrineTransport(new MessengerConnection(MessengerConnection::buildConfiguration('doctrine://default', [
                'queue_name' => $destination,
                'table_name' => 'messenger_messages',
                'auto_setup' => false,
            ]), $senderConnection), $serializer);
            $id = Uuid::v7();
            $sender->send(new Envelope(new ScoreReportCommand($id)));
            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ?', [$destination]));

            $received = [];
            $deadline = microtime(true) + 2.0;
            do {
                // Real worker priority order; a wrong-queue notification must
                // never leave the standard receiver idle for a minute.
                foreach ($transports as $queue => $transport) {
                    $messages = iterator_to_array($transport->get());
                    if ($destination === $queue) {
                        $received = $messages;
                        if ([] !== $received) {
                            break 2;
                        }
                    } else {
                        self::assertSame([], $messages);
                    }
                }
                usleep(100000);
            } while (microtime(true) < $deadline);

            self::assertCount(1, $received, 'An already-idle shared connection must receive a newly committed message promptly.');
            $message = $received[0]->getMessage();
            self::assertInstanceOf(ScoreReportCommand::class, $message);
            self::assertTrue($id->equals($message->reportId));
            $transports[$destination]->ack($received[0]);
            self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = ?', [$destination]));
        } finally {
            $senderConnection->close();
        }
    }

    /** @return iterable<array{string}> */
    public static function laterQueues(): iterable
    {
        yield ['scoring_standard'];
        yield ['post_publication_watcher'];
    }

    /** @return array<string,mixed> */
    private function devTransportOptions(string $queue): array
    {
        $config = Yaml::parseFile(dirname(__DIR__, 2).'/config/packages/messenger.yaml');
        $base = $config['framework']['messenger']['transports'][$queue]['options'] ?? null;
        $dev = $config['when@dev']['framework']['messenger']['transports'][$queue]['options'] ?? [];
        if (!\is_array($base) || !\is_array($dev)) {
            throw new \LogicException('Expected local transport options.');
        }

        return array_replace($base, $dev, ['auto_setup' => false]);
    }
}
