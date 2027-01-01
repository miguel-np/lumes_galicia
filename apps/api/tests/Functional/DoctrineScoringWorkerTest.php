<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Worker;
use Symfony\Component\Uid\Uuid;

final class DoctrineScoringWorkerTest extends IsolatedWebTestCase
{
    public function testRealDoctrineWorkerConsumesOnePrivateScoringMessageWithoutPublishing(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $container = static::getContainer();
        /** @var ManagerRegistry $registry */
        $registry = $container->get(ManagerRegistry::class);
        $factory = new DoctrineTransportFactory($registry);
        $transport = $factory->createTransport('doctrine://default', [
            'queue_name' => 'scoring_high_priority',
            'table_name' => 'messenger_messages',
            'auto_setup' => false,
            'use_notify' => false,
        ], new PhpSerializer());
        $container->set('messenger.transport.scoring_high_priority', $transport);

        ob_start();
        imagejpeg(imagecreatetruecolor(640, 480));
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $client->jsonRequest('POST', '/api/reports', [
            'latitude' => 42.8,
            'longitude' => -8.5,
            'phone_hash' => 'synthetic-doctrine-worker-test',
            'severity' => 'critical',
            'description' => 'Synthetic local worker test',
            'photo_base64' => base64_encode($bytes),
        ]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $id = Uuid::fromString($data['id']);
        self::assertSame(1, $transport->getMessageCount());
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
        /** @var MessageBusInterface $bus */
        $bus = static::getContainer()->get(MessageBusInterface::class);
        $events = new EventDispatcher();
        $worker = new Worker(['scoring_high_priority' => $transport], $bus, $events);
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
        $em = static::entityManager();
        $em->clear();
        $report = $em->getRepository(CitizenReport::class)->find($id);
        self::assertNotNull($report);
        self::assertNull($report->getAiScore());
        self::assertSame('not_assessed', $report->getAiLabels()['decision'] ?? null);
        self::assertSame(ValidationStatus::PENDING, $report->getValidationStatus());
        self::assertNull($report->getPublishedAt());
        self::assertNull($report->getPublishedPhotoUrl());
        self::assertSame(1, $em->getRepository(ModerationQueue::class)->count(['report' => $report]));
    }
}
