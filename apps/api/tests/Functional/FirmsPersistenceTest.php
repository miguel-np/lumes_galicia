<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\IngestFirmsCommand;
use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Repository\FirmsSnapshotStore;
use App\Service\FirmsIngestionService;
use App\Service\FirmsServiceInterface;
use App\Service\FirmsUnavailableException;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class FirmsPersistenceTest extends IsolatedWebTestCase
{
    /** @return array{detection_id:string, observed_at:string, satellite:string, confidence:string, latitude:float, longitude:float, frp:float, ...<string,string|float>} */
    private function detection(\DateTimeImmutable $observed, float $latitude = 42.8, float $longitude = -8.5): array
    {
        return [
            'detection_id' => hash('sha256', sprintf('VIIRS_NOAA20_NRT|NOAA-20|%s|%.6F|%.6F', $observed->format(DATE_ATOM), $latitude, $longitude)),
            'observed_at' => $observed->format(DATE_ATOM),
            'satellite' => 'NOAA-20', 'confidence' => 'n',
            'latitude' => $latitude, 'longitude' => $longitude, 'frp' => 12.3,
            'acq_date' => $observed->format('Y-m-d'), 'acq_time' => $observed->format('Hi'),
        ];
    }

    private function store(): FirmsSnapshotStore
    {
        /** @var FirmsSnapshotStore $store */
        $store = static::getContainer()->get(FirmsSnapshotStore::class);

        return $store;
    }

    public function testIngestionPersistsAndDeduplicatesRealGeographyAndCorrelatesByTimeAndDistance(): void
    {
        $client = static::createClient();
        $now = new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC'));
        $observed = $now->modify('-15 minutes');
        $close = $this->detection($observed);
        $far = $this->detection($observed, 44.0, -6.5);
        $old = $this->detection($observed->modify('-2 days'), 42.8, -8.5);
        $store = $this->store();
        $provider = $this->createMock(FirmsServiceInterface::class);
        $provider->expects(self::exactly(2))->method('fetchActiveFires')->with(1)->willReturn([$close, $close, $far]);
        $clock = new MockClock($now);
        $ingestion = new FirmsIngestionService($provider, $store, $clock);
        self::assertSame('available', $ingestion->ingest(1));
        $clock->modify('+30 seconds');
        self::assertSame('available', $ingestion->ingest(1));
        $db = static::entityManager()->getConnection();
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM fire_detections'));
        self::assertSame(4326, (int) $db->fetchOne('SELECT ST_SRID(position::geometry) FROM fire_detections WHERE detection_id = ?', [$close['detection_id']]));
        self::assertSame(42.8, (float) $db->fetchOne('SELECT ST_Y(position::geometry) FROM fire_detections WHERE detection_id = ?', [$close['detection_id']]));
        // A separate historic observation is retained, but is outside the correlation time window.
        $store->recordSuccess(5, $now, $now, [$old]);
        $report = new CitizenReport();
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-only'));
        $report->setSeverityLevel(SeverityLevel::HIGH);
        $report->setCreatedAt($now);
        static::entityManager()->persist($report);
        static::entityManager()->flush();
        $detections = $store->findNearReport($report->getId()->toRfc4122(), 1000, 3600);
        self::assertCount(1, $detections);
        self::assertSame($close['detection_id'], $detections[0]['detection_id']);
        // Public reads never ask the provider; the exact last successful snapshot is returned.
        $noProvider = $this->createMock(FirmsServiceInterface::class);
        $noProvider->expects(self::never())->method('fetchActiveFires');
        static::getContainer()->set(FirmsServiceInterface::class, $noProvider);
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('available', $body['status']);
        self::assertSame(2, $body['count']);
    }

    public function testNearbyHistoryUsesAcquisitionTimeAndRoundedCoordinates(): void
    {
        $client = static::createClient();
        $now = new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC'));
        $recent = $this->detection($now->modify('-20 minutes'));
        $older = $this->detection($now->modify('-2 days'));
        $expired = $this->detection($now->modify('-4 days'));
        $far = $this->detection($now->modify('-10 minutes'), 43.1, -8.5);
        $this->store()->recordSuccess(5, $now, $now, [$recent, $older, $expired, $far]);

        $client->request('GET', '/api/firms/history?lat=42.80&lon=-8.50');
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([$recent['detection_id'], $older['detection_id']], array_column($body['observations'], 'detection_id'));
        self::assertSame(72, $body['window_hours']);
        self::assertSame(15000, $body['radius_m']);
        self::assertFalse($body['truncated']);

        $client->request('GET', '/api/firms/history?lat=42.8001&lon=-8.50');
        self::assertResponseStatusCodeSame(400);
    }

    public function testFailureRetainsLastSuccessfulSnapshotWithoutReportingStaleCountAsCurrent(): void
    {
        $client = static::createClient();
        $now = new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC'));
        $store = $this->store();
        $detection = $this->detection($now->modify('-20 minutes'));
        $store->recordSuccess(1, $now, $now, [$detection]);
        $provider = $this->createMock(FirmsServiceInterface::class);
        $provider->method('fetchActiveFires')->willThrowException(new FirmsUnavailableException());
        $clock = new MockClock($now->modify('+1 minute'));
        self::assertSame('unavailable', (new FirmsIngestionService($provider, $store, $clock))->ingest(1));
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseStatusCodeSame(503);
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $body['status']);
        self::assertNull($body['count']);
        self::assertSame([], $body['fires']);
        self::assertSame(1, $body['last_known']['count']);
        self::assertSame($now->format(DATE_ATOM), $body['last_known']['fetched_at']);
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM fire_detections'));
    }

    public function testNewerEmptySnapshotReplacesCountButKeepsHistoricalDetections(): void
    {
        $client = static::createClient();
        $now = new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC'));
        $store = $this->store();
        $store->recordSuccess(1, $now, $now, [$this->detection($now->modify('-20 minutes'))]);
        $newer = $now->modify('+1 minute');
        self::assertTrue($store->recordSuccess(1, $newer, $newer, []));
        self::assertFalse($store->recordSuccess(1, $now->modify('+30 seconds'), $newer, [$this->detection($now->modify('-10 minutes'))]));
        $client->request('GET', '/api/firms/statistics');
        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('empty', $body['status']);
        self::assertSame(0, $body['total_fires']);
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM fire_detections'));
    }

    public function testDatabaseFailureRollsBackDetectionsAndSnapshotAtomically(): void
    {
        static::createClient();
        $now = new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC'));
        $store = $this->store();
        $db = static::entityManager()->getConnection();
        $db->executeStatement("CREATE FUNCTION synthetic_firms_snapshot_failure() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'synthetic snapshot persistence failure'; END; $$ LANGUAGE plpgsql");
        $db->executeStatement('CREATE TRIGGER synthetic_snapshot_failure BEFORE UPDATE ON firms_source_snapshots FOR EACH ROW EXECUTE FUNCTION synthetic_firms_snapshot_failure()');

        try {
            try {
                $store->recordSuccess(1, $now, $now, [$this->detection($now->modify('-15 minutes'))]);
                self::fail('Synthetic update failure should roll back the entire snapshot');
            } catch (DriverException) {
                self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM fire_detections'));
                self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM firms_source_snapshots'));
            }
        } finally {
            $db->executeStatement('DROP TRIGGER synthetic_snapshot_failure ON firms_source_snapshots');
            $db->executeStatement('DROP FUNCTION synthetic_firms_snapshot_failure()');
        }
        self::assertTrue($store->recordSuccess(1, $now, $now, [$this->detection($now->modify('-15 minutes'))]));
    }

    public function testExplicitIngestionCommandStoresSnapshotAndRejectsInvalidRange(): void
    {
        static::createClient();
        $provider = $this->createMock(FirmsServiceInterface::class);
        $provider->expects(self::once())->method('fetchActiveFires')->with(1)->willReturn([]);
        $store = $this->store();
        $clock = new MockClock(new \DateTimeImmutable('-2 minutes', new \DateTimeZone('UTC')));
        $command = new CommandTester(new IngestFirmsCommand(new FirmsIngestionService($provider, $store, $clock)));
        self::assertSame(2, $command->execute(['--days' => '6']));
        self::assertSame(0, $command->execute(['--days' => '1']));
        self::assertStringContainsString('status: empty', $command->getDisplay());
        $view = $store->view(1, new \DateTimeImmutable('now'));
        self::assertSame('empty', $view['status']);
        self::assertSame(0, $view['count']);
    }

    public function testOldSnapshotIsNotCurrentEvenIfItsLastAttemptSucceeded(): void
    {
        $client = static::createClient();
        $old = new \DateTimeImmutable('-2 hours', new \DateTimeZone('UTC'));
        $this->store()->recordSuccess(1, $old, $old, [$this->detection($old->modify('-1 hour'))]);
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseStatusCodeSame(503);
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('stale', $body['status']);
        self::assertNull($body['count']);
        self::assertSame(1, $body['last_known']['count']);
    }
}
