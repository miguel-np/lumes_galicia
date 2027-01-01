<?php

declare(strict_types=1);

namespace App\Tests\Unit\Message;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Message\Command\ScoreReportCommand;
use App\Message\Handler\StartScoringHandler;
use App\Repository\CitizenReportRepository;
use App\Service\Scoring\AggregatedScore;
use App\Service\Scoring\ImageScoringServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class PrivateImageScoringHandlerTest extends TestCase
{
    public function testScoringWorkerNeverFollowsLegacyOriginalOrPublishedUrl(): void
    {
        $report = new CitizenReport();
        $report->setPhotoUrl('http://127.0.0.1/private');
        $report->setPublishedPhotoUrl('http://[::1]/private');
        $repository = $this->createMock(CitizenReportRepository::class);
        $repository->method('find')->willReturn($report);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::never())->method('flush');
        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::never())->method('readOriginal');
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::never())->method('scoreBytes');

        (new StartScoringHandler($em, $scoring, $storage))(new ScoreReportCommand($report->getId()));
    }

    public function testTerminalReportDoesNotTriggerDelayedScoringMediaRead(): void
    {
        $report = new CitizenReport();
        $report->setPhotoS3Key('originals/2026/06/13/0189c5d5-6f33-7c1d-8ace-120000000001.jpg');
        $report->setValidationStatus(ValidationStatus::REJECTED);
        $repository = $this->createMock(CitizenReportRepository::class);
        $repository->method('find')->willReturn($report);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::never())->method('flush');
        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::never())->method('readOriginal');
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::never())->method('scoreBytes');

        (new StartScoringHandler($em, $scoring, $storage))(new ScoreReportCommand($report->getId()));
        self::assertNull($report->getAiScore());
    }

    public function testModerationDecisionDuringScoringDoesNotAllowLateEvidenceWrites(): void
    {
        $report = new CitizenReport();
        $key = 'originals/2026/06/13/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $report->setPhotoS3Key($key);
        $repository = $this->createMock(CitizenReportRepository::class);
        $repository->method('find')->willReturn($report);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $fn) => $fn($em));
        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::once())->method('readOriginal')->with($key)->willReturn('synthetic image data');
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::once())->method('scoreBytes')->willReturnCallback(static function () use ($report): AggregatedScore {
            $report->setValidationStatus(ValidationStatus::REJECTED);

            return new AggregatedScore(combinedScore: 0.4);
        });

        (new StartScoringHandler($em, $scoring, $storage))(new ScoreReportCommand($report->getId()));
        self::assertNull($report->getAiScore());
        self::assertNull($report->getAiLabels());
        self::assertSame(ValidationStatus::REJECTED, $report->getValidationStatus());
    }

    public function testScoringWorkerReadsTrustedStorageEvenIfLegacyUrlExists(): void
    {
        $report = new CitizenReport();
        $key = 'originals/2026/06/13/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $report->setPhotoS3Key($key);
        $report->setPhotoUrl('https://example.invalid/redirect');
        $repository = $this->createMock(CitizenReportRepository::class);
        $repository->method('find')->willReturn($report);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->expects(self::once())->method('refresh')->with($report, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
        $em->expects(self::once())->method('wrapInTransaction')->willReturnCallback(static fn (callable $fn) => $fn($em));
        $storage = $this->createMock(S3StorageServiceInterface::class);
        $storage->expects(self::once())->method('readOriginal')->with($key)->willReturn('synthetic image data');
        $scoring = $this->createMock(ImageScoringServiceInterface::class);
        $scoring->expects(self::once())->method('scoreBytes')->with('synthetic image data')->willReturn(new AggregatedScore(combinedScore: 0.4));

        (new StartScoringHandler($em, $scoring, $storage))(new ScoreReportCommand($report->getId()));
        self::assertSame(0.4, $report->getAiScore());
    }
}
