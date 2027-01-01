<?php

declare(strict_types=1);

namespace App\Message\Handler;

use App\Entity\CitizenReport;
use App\Message\Command\ScoreReportCommand;
use App\Service\Scoring\ImageScoringServiceInterface;
use App\Service\Storage\S3StorageServiceInterface;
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

        $report->setAiScore($score->combinedScore);
        $report->setAiLabels($score->toArray());
        $report->setUpdatedAt(new \DateTimeImmutable());

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $this->logger?->info('StartScoringHandler: scoring complete for report {id}', [
            'id' => $command->reportId->toRfc4122(),
            'combined_score' => $score->combinedScore,
            'decision' => $score->decision,
        ]);
    }
}
