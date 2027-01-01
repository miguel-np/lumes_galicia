<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Entity\ModerationQueue;
use App\Message\Command\ScoreReportCommand;
use App\Service\Scoring\AggregatedScore;
use App\Service\Scoring\ImageScoringServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

final class DoctrineScoringWorkerTest extends IsolatedWebTestCase
{
    use DoctrineMessengerWorkerTrait;

    /** @return iterable<string, array{string, string}> */
    public static function scoringCases(): iterable
    {
        yield 'high priority' => ['critical', 'scoring_high_priority'];
        yield 'standard priority' => ['medium', 'scoring_standard'];
    }

    #[DataProvider('scoringCases')]
    public function testRealDoctrineWorkerConsumesOnePrivateScoringMessageWithoutPublishing(string $severity, string $queue): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $transport = $this->realTransport($queue);

        ob_start();
        imagejpeg(imagecreatetruecolor(640, 480));
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $client->jsonRequest('POST', '/api/reports', [
            'latitude' => 42.8,
            'longitude' => -8.5,
            'phone_hash' => 'synthetic-doctrine-worker-test',
            'severity' => $severity,
            'description' => 'Synthetic local worker test',
            'photo_base64' => base64_encode($bytes),
        ]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $id = Uuid::fromString($data['id']);
        $this->consumeExactlyOne($queue, $transport);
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

    /** @return iterable<string, array{string, ValidationStatus}> */
    public static function concurrentDecisionCases(): iterable
    {
        yield 'scoring while moderator decides' => ['scoring_standard', ValidationStatus::PENDING];
    }

    #[DataProvider('concurrentDecisionCases')]
    public function testRealWorkerRechecksDecisionCommittedOnIndependentConnection(string $queue, ValidationStatus $initial): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $container = static::getContainer();
        $transport = $this->realTransport($queue);
        $em = static::entityManager();
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'local-concurrency-evidence'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setValidationStatus($initial);
        $published = new \DateTimeImmutable('2026-12-30T12:00:00+00:00');
        if (ValidationStatus::VALIDATED === $initial) {
            $report->setPublishedAt($published);
        }
        $key = 'originals/2026/12/30/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $report->setPhotoS3Key($key);
        $em->persist($report);
        $em->flush();
        $id = $report->getId();
        $independent = DriverManager::getConnection($em->getConnection()->getParams());

        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::once())->method('readOriginal')->with($key)->willReturn('synthetic-only-image');
        $container->set(S3StorageServiceInterface::class, $storage);
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::once())->method('scoreBytes')->willReturnCallback(static function () use ($independent, $id): AggregatedScore {
            // This models a second database connection committing a terminal
            // decision while the worker is outside its write-lock boundary.
            self::assertSame(1, $independent->executeStatement(
                'UPDATE citizen_reports SET validation_status = ?, published_at = NULL WHERE id = ?',
                [ValidationStatus::REJECTED->value, $id->toRfc4122()],
            ));

            return new AggregatedScore(combinedScore: 0.9, decision: 'manual_review');
        });
        $container->set(ImageScoringServiceInterface::class, $scoring);

        try {
            /** @var MessageBusInterface $bus */
            $bus = $container->get(MessageBusInterface::class);
            $bus->dispatch(new ScoreReportCommand($id));
            $this->consumeExactlyOne($queue, $transport);
            $em->clear();
            $saved = $em->getRepository(CitizenReport::class)->find($id);
            self::assertNotNull($saved);
            self::assertSame(ValidationStatus::REJECTED, $saved->getValidationStatus());
            self::assertNull($saved->getPublishedAt());
            self::assertNull($saved->getAiScore());
            self::assertNull($saved->getAiLabels());
        } finally {
            $independent->close();
        }
    }
}
