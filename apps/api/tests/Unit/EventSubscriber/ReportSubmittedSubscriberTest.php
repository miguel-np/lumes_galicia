<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\CitizenReport;
use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use App\Event\ReportSubmittedEvent;
use App\EventSubscriber\ReportSubmittedSubscriber;
use App\Message\Command\ScoreReportCommand;
use App\Repository\ModerationQueueRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

class ReportSubmittedSubscriberTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private MessageBusInterface&MockObject $messageBus;
    private ModerationQueueRepository&MockObject $queues;
    private LoggerInterface&MockObject $logger;
    private ReportSubmittedSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->messageBus = $this->createMock(MessageBusInterface::class);
        $this->queues = $this->createMock(ModerationQueueRepository::class);
        $this->queues->method('findOneByReportId')->willReturn(null);
        $this->entityManager->method('wrapInTransaction')->willReturnCallback(fn (callable $work) => $work($this->entityManager));
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->subscriber = new ReportSubmittedSubscriber(
            $this->entityManager,
            $this->queues,
            $this->messageBus,
            $this->logger,
        );
    }

    private function createReport(): CitizenReport
    {
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', '111222333'));
        $report->setReportedLatitude(42.8778);
        $report->setReportedLongitude(-8.5472);
        $report->setReportDescription('Lume avistado');
        $report->setSeverityLevel(\App\Entity\Enum\SeverityLevel::HIGH);

        $this->entityManager->method('find')->with(CitizenReport::class, $report->getId(), LockMode::PESSIMISTIC_WRITE)->willReturn($report);

        return $report;
    }

    public function testItCreatesModerationQueue(): void
    {
        $report = $this->createReport();

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (ModerationQueue $queue) use ($report): bool {
                return $queue->getReport() === $report
                    && ModerationStatus::PENDING === $queue->getStatus();
            }));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->willReturn(new Envelope(new \stdClass()));

        $this->logger
            ->expects($this->once())
            ->method('info');

        $event = new ReportSubmittedEvent($report);
        ($this->subscriber)($event);
    }

    public function testItDispatchesScoreReportCommand(): void
    {
        $report = $this->createReport();

        $this->entityManager
            ->expects($this->once())
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(function (ScoreReportCommand $command) use ($report): bool {
                return $command->reportId->equals($report->getId());
            }), $this->callback(static fn (array $stamps): bool => 1 === count($stamps) && $stamps[0] instanceof TransportNamesStamp && ['scoring_high_priority'] === $stamps[0]->getTransportNames()))
            ->willReturn(new Envelope(new \stdClass()));

        $this->logger
            ->expects($this->once())
            ->method('info');

        $event = new ReportSubmittedEvent($report);
        ($this->subscriber)($event);
    }

    public function testItLogsSubmission(): void
    {
        $report = $this->createReport();

        $this->entityManager
            ->expects($this->once())
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->willReturn(new Envelope(new \stdClass()));

        $this->logger
            ->expects($this->once())
            ->method('info')
            ->with(
                $this->stringContains('ReportSubmittedSubscriber'),
                $this->arrayHasKey('reportId'),
            );

        $event = new ReportSubmittedEvent($report);
        ($this->subscriber)($event);
    }

    public function testItSetsCorrectPriorityOnQueue(): void
    {
        $report = $this->createReport();
        $expectedPriority = $report->getSeverityLevel()->numericValue();

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (ModerationQueue $queue) use ($expectedPriority): bool {
                return $queue->getPriority() === $expectedPriority;
            }));

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->willReturn(new Envelope(new \stdClass()));

        $this->logger
            ->expects($this->once())
            ->method('info');

        $event = new ReportSubmittedEvent($report);
        ($this->subscriber)($event);
    }
}
