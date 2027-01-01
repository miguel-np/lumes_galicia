<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\IngestionDiagnosticsCommand;
use App\Repository\FirmsSnapshotStore;
use App\Service\IngestionDiagnostics;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class IngestionDiagnosticsTest extends IsolatedWebTestCase
{
    public function testReportsAbsentSourceAndEmptyPersistedQueuesWithoutFalseHealth(): void
    {
        static::createClient();
        $now = new \DateTimeImmutable('2027-01-01T10:00:00+00:00');
        $command = $this->command($now);
        self::assertSame(Command::SUCCESS, $command->execute([]));
        $data = $this->decode($command);
        self::assertSame('measured', $data['status']);
        self::assertSame('persisted_doctrine_queue_rows_only', $data['queue_scope']);
        self::assertSame('satellite_thermal_detections', $data['firms']['metric']);
        self::assertSame('unavailable', $data['firms']['status']);
        self::assertNull($data['firms']['current_count']);
        self::assertNull($data['firms']['last_success_at']);
        self::assertSame(0, $data['queues']['scoring_standard']['ready_unclaimed']);
        self::assertNull($data['queues']['scoring_standard']['oldest_ready_age_seconds']);
    }

    public function testRealPersistedRowsDifferentiateDelayedWatcherFromReadyAndPreviouslyDelivered(): void
    {
        static::createClient();
        $now = new \DateTimeImmutable('2027-01-01T10:00:00+00:00');
        $db = static::entityManager()->getConnection();
        $this->insert($db, 'scoring_standard', $now->modify('-2 minutes'));
        $this->insert($db, 'scoring_standard', $now->modify('-15 seconds'));
        $this->insert($db, 'scoring_standard', $now->modify('-1 minute'), $now->modify('-20 seconds'));
        $this->insert($db, 'post_publication_watcher', $now->modify('+72 hours'));
        $this->insert($db, 'failed', $now->modify('-1 hour'));
        $this->insert($db, 'private-unknown-fixture', $now->modify('-1 hour'));
        $this->store()->recordSuccess(1, $now->modify('-10 minutes'), $now->modify('-9 minutes'), []);
        $command = $this->command($now);
        self::assertSame(Command::SUCCESS, $command->execute([]));
        $data = $this->decode($command);
        self::assertSame('2027-01-01T10:00:00+00:00', $data['measured_at']);
        self::assertSame(['total' => 3, 'ready_unclaimed' => 2, 'delayed' => 0, 'due_previously_delivered' => 1, 'oldest_ready_age_seconds' => 120], $data['queues']['scoring_standard']);
        self::assertSame(['total' => 1, 'ready_unclaimed' => 0, 'delayed' => 1, 'due_previously_delivered' => 0, 'oldest_ready_age_seconds' => null], $data['queues']['post_publication_watcher']);
        self::assertSame(1, $data['queues']['failed']['total']);
        self::assertSame(1, $data['unknown_queue_rows']);
        self::assertSame('empty', $data['firms']['status']);
        self::assertSame(0, $data['firms']['current_count']);
        self::assertSame('2027-01-01T09:51:00+00:00', $data['firms']['last_success_at']);
        self::assertSame(540, $data['firms']['last_success_age_seconds']);
        self::assertStringNotContainsString('private-unknown-fixture', $command->getDisplay());
        self::assertStringNotContainsString('secret-payload-fixture', $command->getDisplay());
        self::assertSame(6, (int) $db->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
    }

    public function testStaleAndFailedSnapshotsNeverExposeLastCountAsCurrent(): void
    {
        static::createClient();
        $now = new \DateTimeImmutable('2027-01-01T10:00:00+00:00');
        $store = $this->store();
        $observed = $now->modify('-45 minutes');
        $latitude = 42.8;
        $longitude = -8.5;
        $detectionId = hash('sha256', sprintf('VIIRS_NOAA20_NRT|NOAA-20|%s|%.6F|%.6F', $observed->format(DATE_ATOM), $latitude, $longitude));
        $store->recordSuccess(1, $now->modify('-41 minutes'), $now->modify('-40 minutes'), [[
            'detection_id' => $detectionId,
            'observed_at' => $observed->format(DATE_ATOM),
            'satellite' => 'NOAA-20',
            'confidence' => 'n',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'frp' => 12.3,
            'acq_date' => $observed->format('Y-m-d'),
            'acq_time' => $observed->format('Hi'),
        ]]);
        $fresh = $this->command($now->modify('-35 minutes'));
        self::assertSame(Command::SUCCESS, $fresh->execute([]));
        $freshData = $this->decode($fresh);
        self::assertSame('available', $freshData['firms']['status']);
        self::assertSame(1, $freshData['firms']['current_count']);
        self::assertStringNotContainsString($detectionId, $fresh->getDisplay());
        self::assertArrayNotHasKey('fires', $freshData['firms']);
        $command = $this->command($now);
        self::assertSame(Command::SUCCESS, $command->execute([]));
        $data = $this->decode($command);
        self::assertSame('stale', $data['firms']['status']);
        self::assertNull($data['firms']['current_count']);
        self::assertSame(2400, $data['firms']['last_success_age_seconds']);
        $store->recordFailure(1, $now->modify('-1 minute'), 'unavailable');
        $command = $this->command($now);
        self::assertSame(Command::SUCCESS, $command->execute([]));
        $data = $this->decode($command);
        self::assertSame('unavailable', $data['firms']['status']);
        self::assertNull($data['firms']['current_count']);
        self::assertSame('2027-01-01T09:20:00+00:00', $data['firms']['last_success_at']);
    }

    public function testCommandIsRegisteredAndAutowiredInTheLocalKernel(): void
    {
        static::createClient();
        self::assertNotNull(static::$kernel);
        $application = new Application(static::$kernel);
        $command = new CommandTester($application->find('app:diagnostics:ingestion'));
        self::assertSame(Command::SUCCESS, $command->execute([]));
        self::assertSame('measured', $this->decode($command)['status']);
    }

    public function testRejectsNonLocalEnvironmentAndRedactsDatabaseFailure(): void
    {
        $now = new \DateTimeImmutable('2027-01-01T10:00:00+00:00');
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('fetchAllAssociative');
        $db->expects(self::never())->method('fetchAssociative');
        $prod = new CommandTester(new IngestionDiagnosticsCommand(new IngestionDiagnostics($db, new FirmsSnapshotStore($db), 'prod', new MockClock($now))));
        self::assertSame(Command::FAILURE, $prod->execute([]));
        self::assertSame(['status' => 'unavailable'], $this->decode($prod));

        $remote = $this->createMock(Connection::class);
        $remote->method('getParams')->willReturn(['host' => 'remote.example.invalid']);
        $remote->expects(self::never())->method('fetchAllAssociative');
        $remote->expects(self::never())->method('fetchAssociative');
        $nonlocal = new CommandTester(new IngestionDiagnosticsCommand(new IngestionDiagnostics($remote, new FirmsSnapshotStore($remote), 'test', new MockClock($now))));
        self::assertSame(Command::FAILURE, $nonlocal->execute([]));
        self::assertSame(['status' => 'unavailable'], $this->decode($nonlocal));

        $failing = $this->createMock(Connection::class);
        $failing->method('getParams')->willReturn(['host' => '127.0.0.1']);
        $failing->method('fetchAllAssociative')->willThrowException(new \RuntimeException('private-secret-fixture'));
        $error = new CommandTester(new IngestionDiagnosticsCommand(new IngestionDiagnostics($failing, new FirmsSnapshotStore($failing), 'test', new MockClock($now))));
        self::assertSame(Command::FAILURE, $error->execute([]));
        self::assertSame(['status' => 'unavailable'], $this->decode($error));
        self::assertStringNotContainsString('private-secret-fixture', $error->getDisplay());
    }

    private function command(\DateTimeImmutable $now): CommandTester
    {
        $diagnostics = new IngestionDiagnostics(static::entityManager()->getConnection(), $this->store(), 'test', new MockClock($now));

        return new CommandTester(new IngestionDiagnosticsCommand($diagnostics));
    }

    private function store(): FirmsSnapshotStore
    {
        $store = static::getContainer()->get(FirmsSnapshotStore::class);
        self::assertInstanceOf(FirmsSnapshotStore::class, $store);

        return $store;
    }

    private function insert(Connection $db, string $queue, \DateTimeImmutable $available, ?\DateTimeImmutable $delivered = null): void
    {
        $db->insert('messenger_messages', [
            'body' => 'secret-payload-fixture',
            'headers' => 'secret-payload-fixture',
            'queue_name' => $queue,
            'created_at' => $available->modify('-1 minute')->format(DATE_ATOM),
            'available_at' => $available->format(DATE_ATOM),
            'delivered_at' => $delivered?->format(DATE_ATOM),
        ]);
    }

    /** @return array<string,mixed> */
    private function decode(CommandTester $command): array
    {
        $decoded = json_decode($command->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
