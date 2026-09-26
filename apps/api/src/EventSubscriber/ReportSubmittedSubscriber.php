<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use App\Event\ReportSubmittedEvent;
use App\Message\Command\ScoreReportCommand;
use App\Repository\ModerationQueueRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsEventListener]
final readonly class ReportSubmittedSubscriber
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ModerationQueueRepository $moderationQueueRepository,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ReportSubmittedEvent $event): void
    {
        $report = $event->report;

        if ($this->moderationQueueRepository->findOneByReportId($report->getId()) !== null) {
            $this->logger->info('ReportSubmittedSubscriber: moderation queue already exists for report {reportId}', [
                'reportId' => $report->getId()->toRfc4122(),
            ]);

            return;
        }

        $queue = new ModerationQueue();
        $queue->setReport($report);
        $queue->setStatus(ModerationStatus::PENDING);
        $queue->setPriority($report->getSeverityLevel()->numericValue());

        $this->entityManager->persist($queue);
        $this->entityManager->flush();

        $this->messageBus->dispatch(new ScoreReportCommand($report->getId()));

        $this->logger->info('ReportSubmittedSubscriber: report {reportId} submitted, moderation queue created, scoring dispatched', [
            'reportId' => $report->getId()->toRfc4122(),
        ]);
    }
}
