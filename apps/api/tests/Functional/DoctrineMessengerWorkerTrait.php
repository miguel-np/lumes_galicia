<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Worker;

trait DoctrineMessengerWorkerTrait
{
    private function realTransport(string $queue): DoctrineTransport
    {
        $container = static::getContainer();
        /** @var ManagerRegistry $registry */
        $registry = $container->get(ManagerRegistry::class);
        $transport = (new DoctrineTransportFactory($registry))->createTransport('doctrine://default', [
            'queue_name' => $queue,
            'table_name' => 'messenger_messages',
            'auto_setup' => false,
            'use_notify' => false,
        ], new PhpSerializer());
        $container->set('messenger.transport.'.$queue, $transport);

        return $transport;
    }

    private function consumeExactlyOne(string $queue, DoctrineTransport $transport): void
    {
        self::assertSame(1, $transport->getMessageCount());
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
        /** @var MessageBusInterface $bus */
        $bus = static::getContainer()->get(MessageBusInterface::class);
        $events = new EventDispatcher();
        $worker = new Worker([$queue => $transport], $bus, $events);
        $handled = 0;
        $failed = 0;
        $events->addListener(WorkerMessageHandledEvent::class, static function () use (&$handled, $worker): void {
            ++$handled;
            $worker->stop();
        });
        $events->addListener(WorkerMessageFailedEvent::class, static function () use (&$failed, $worker): void {
            ++$failed;
            $worker->stop();
        });
        $worker->run(['time_limit' => 4, 'sleep' => 10000]);
        self::assertSame(1, $handled);
        self::assertSame(0, $failed);
        self::assertSame(0, $transport->getMessageCount());
    }
}
