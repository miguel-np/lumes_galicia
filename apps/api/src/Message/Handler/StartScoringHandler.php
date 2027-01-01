<?php

declare(strict_types=1);

namespace App\Message\Handler;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Message\Command\ScoreReportCommand;
use App\Service\Scoring\ImageScoringServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class StartScoringHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ImageScoringServiceInterface $imageScoringService,
        private readonly S3StorageServiceInterface $storage,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ScoreReportCommand $command): void
    {
        $report = $this->entityManager->getRepository(CitizenReport::class)->find($command->reportId);

        if (!$report instanceof CitizenReport) {
            $this->logger?->warning('StartScoringHandler: report not found: {id}', [
                'id' => $command->reportId->toRfc4122(),
            ]);

            return;
        }

        if (ValidationStatus::PENDING !== $report->getValidationStatus()) {
            return;
        }

        $key = $report->getPhotoS3Key();

        if (null === $key) {
            $this->logger?->warning('StartScoringHandler: report has no private image key: {id}', [
                'id' => $command->reportId->toRfc4122(),
            ]);

            return;
        }

        $this->logger?->info('StartScoringHandler: scoring report {id}', [
            'id' => $command->reportId->toRfc4122(),
        ]);

        $score = $this->imageScoringService->scoreBytes($this->storage->readOriginal($key));

        // Provider/storage work happens outside the DB lock. Re-read the
        // latest state under a row lock before persisting any evidence.
        $updated = $this->entityManager->wrapInTransaction(function () use ($report, $key, $score): bool {
            $this->entityManager->refresh($report, LockMode::PESSIMISTIC_WRITE);
            if (ValidationStatus::PENDING !== $report->getValidationStatus() || $report->getPhotoS3Key() !== $key) {
                return false;
            }
            $labels = $score->toArray();
            if ($report->getAiScore() === $score->combinedScore && $report->getAiLabels() === $labels) {
                return false;
            }
            $report->setAiScore($score->combinedScore);
            $report->setAiLabels($labels);
            $report->setUpdatedAt(new \DateTimeImmutable());

            return true;
        });
        if (!$updated) {
            return;
        }

        $this->logger?->info('StartScoringHandler: scoring complete for report {id}', [
            'id' => $command->reportId->toRfc4122(),
            'combined_score' => $score->combinedScore,
            'decision' => $score->decision,
        ]);
    }
}
