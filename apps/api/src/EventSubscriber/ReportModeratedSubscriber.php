<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Enum\ValidationStatus;
use App\Event\ReportModeratedEvent;
use App\Message\Command\PostPublicationWatchCommand;
use App\Service\Reputation\ReputationServiceInterface;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

#[AsEventListener]
final readonly class ReportModeratedSubscriber
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReputationServiceInterface $reputationService,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ReportModeratedEvent $event): void
    {
        $report    = $event->report;
        $moderator = $event->moderator;

        if ($event->action === 'approve') {
            if ($report->getValidationStatus() === ValidationStatus::VALIDATED) {
                $this->logger->info('ReportModeratedSubscriber: report {reportId} already approved', ['reportId' => $report->getId()->toRfc4122()]);
                return;
            }
            $publishedAt = new DateTimeImmutable();

            $report->setPublishedAt($publishedAt);
            $report->setValidationStatus(ValidationStatus::VALIDATED);
            $report->setModerator($moderator);

            $this->entityManager->persist($report);
            $this->entityManager->flush();

            $this->messageBus->dispatch(
                new PostPublicationWatchCommand($report->getId(), $publishedAt),
                [new DelayStamp(72 * 3600 * 1000)],
            );

            $this->reputationService->recordValidatedReport($moderator);

            $this->logger->info('ReportModeratedSubscriber: report {reportId} approved by moderator {moderatorId}', [
                'reportId'    => $report->getId()->toRfc4122(),
                'moderatorId' => $moderator->getId()->toRfc4122(),
            ]);
        } elseif ($event->action === 'reject') {
            if ($report->getValidationStatus() === ValidationStatus::REJECTED) {
                $this->logger->info('ReportModeratedSubscriber: report {reportId} already rejected', ['reportId' => $report->getId()->toRfc4122()]);
                return;
            }
            $report->setValidationStatus(ValidationStatus::REJECTED);
            $report->setModerator($moderator);

            $this->entityManager->persist($report);
            $this->entityManager->flush();

            $this->reputationService->recordRejectedReport($moderator);

            $this->logger->info('ReportModeratedSubscriber: report {reportId} rejected by moderator {moderatorId}', [
                'reportId'    => $report->getId()->toRfc4122(),
                'moderatorId' => $moderator->getId()->toRfc4122(),
            ]);
        }
    }
}
