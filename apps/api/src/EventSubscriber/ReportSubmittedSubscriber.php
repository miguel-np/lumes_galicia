<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\CitizenReport;
use App\Entity\Enum\ModerationStatus;
use App\Entity\Enum\SeverityLevel;
use App\Entity\ModerationQueue;
use App\Event\ReportSubmittedEvent;
use App\Message\Command\ScoreReportCommand;
use App\Repository\ModerationQueueRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

#[AsEventListener]
final readonly class ReportSubmittedSubscriber
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ModerationQueueRepository $queues,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ReportSubmittedEvent $event): void
    {
        $this->entityManager->wrapInTransaction(function () use ($event): void {
            $report = $this->entityManager->find(CitizenReport::class, $event->report->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$report instanceof CitizenReport) {
                throw new \LogicException('Submitted report must be persisted before dispatch.');
            }
            // Serialize replay attempts per report. The unique DB constraint is a final guard.
            if (null !== $this->queues->findOneByReportId($report->getId())) {
                return;
            }
            $queue = new ModerationQueue();
            $queue->setReport($report);
            $queue->setStatus(ModerationStatus::PENDING);
            $queue->setPriority($report->getSeverityLevel()->numericValue());
            $this->entityManager->persist($queue);
            $this->entityManager->flush();

            $transport = in_array($report->getSeverityLevel(), [SeverityLevel::HIGH, SeverityLevel::CRITICAL], true)
                ? 'scoring_high_priority'
                : 'scoring_standard';
            $this->messageBus->dispatch(new ScoreReportCommand($report->getId()), [new TransportNamesStamp([$transport])]);

            $this->logger->info('ReportSubmittedSubscriber: report {reportId} submitted, moderation queue created, scoring dispatched', [
                'reportId' => $report->getId()->toRfc4122(),
            ]);
        });
    }
}
