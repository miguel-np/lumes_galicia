<?php

declare(strict_types=1);

namespace App\Message\Handler;

use App\Entity\CitizenReport;
use App\Message\Command\PostPublicationWatchCommand;
use App\Repository\CitizenReportRepository;
use App\Service\Scoring\ImageScoringService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

use function array_filter;
use function count;

#[AsMessageHandler]
final readonly class PostPublicationWatchHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ImageScoringService $scoringService,
        private CitizenReportRepository $reportRepository,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(PostPublicationWatchCommand $command): void
    {
        $report = $this->entityManager->getRepository(CitizenReport::class)->find($command->reportId);

        if ($report === null) {
            $this->logger?->warning('PostPublicationWatchHandler: report {reportId} not found', [
                'reportId' => $command->reportId->toRfc4122(),
            ]);

            return;
        }

        $photoUrl = $report->getPublishedPhotoUrl() ?? $report->getPhotoUrl();

        if ($photoUrl === null) {
            $this->logger?->info('PostPublicationWatchHandler: report {reportId} has no photo, skipping', [
                'reportId' => $command->reportId->toRfc4122(),
            ]);

            return;
        }

        $this->logger?->info('PostPublicationWatchHandler: monitoring report {reportId} published at {publishedAt}', [
            'reportId'    => $command->reportId->toRfc4122(),
            'publishedAt' => $command->publishedAt->format('c'),
        ]);

        $aggregatedScore = $this->scoringService->score($photoUrl);

        $previousAiScore = $report->getAiScore() ?? 0.0;
        $newAiScore      = $aggregatedScore->getDecisionConfidence();

        if ($newAiScore > $previousAiScore) {
            $report->setAiScore($newAiScore);
            $report->setAiLabels($aggregatedScore->toArray());
        }

        $nearbyReports = $this->reportRepository->findByLocation(
            $report->getReportedLatitude(),
            $report->getReportedLongitude(),
            1.0
        );

        $nearbyCount = count(array_filter($nearbyReports, static fn (CitizenReport $r) =>
            !$r->getId()->equals($report->getId())
        ));

        if ($nearbyCount > 0) {
            $this->logger?->info('PostPublicationWatchHandler: found {count} nearby reports within 1km', [
                'reportId' => $command->reportId->toRfc4122(),
                'count'    => $nearbyCount,
            ]);
        }

        $report->setUpdatedAt(new DateTimeImmutable());
        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $this->logger?->info('PostPublicationWatchHandler: completed monitoring for report {reportId}', [
            'reportId'      => $command->reportId->toRfc4122(),
            'previousScore' => $previousAiScore,
            'newScore'      => $newAiScore,
            'nearbyReports' => $nearbyCount,
        ]);
    }
}
