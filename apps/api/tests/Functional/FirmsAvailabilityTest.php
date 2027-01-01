<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Repository\FirmsSnapshotStore;
use App\Service\CircuitBreakerInterface;
use App\Service\FirmsIngestionService;
use App\Service\FirmsService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FirmsAvailabilityTest extends IsolatedWebTestCase
{
    private const HEADER = "latitude,longitude,bright_ti4,scan,track,acq_date,acq_time,satellite,instrument,confidence,version,bright_ti5,frp,daynight\n";

    private function configure(string $body, string $key = 'synthetic-only', int $httpCode = 200): void
    {
        $breaker = $this->createMock(CircuitBreakerInterface::class);
        $breaker->method('isAvailable')->willReturn(true);
        $clock = new MockClock('2027-01-01T12:00:00Z');
        $service = new FirmsService(
            new MockHttpClient(new MockResponse($body, ['http_code' => $httpCode])),
            $breaker,
            $key,
            clock: $clock,
        );
        $container = static::getContainer();
        $container->set(ClockInterface::class, $clock);
        /** @var FirmsSnapshotStore $store */
        $store = $container->get(FirmsSnapshotStore::class);
        (new FirmsIngestionService($service, $store, $clock))->ingest();
    }

    public function testMissingConfigurationIsUnavailableNotZeroDetections(): void
    {
        $client = static::createClient();
        $this->configure('', '');
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseStatusCodeSame(503);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $data['status']);
        self::assertNull($data['count']);
        self::assertSame([], $data['fires']);
    }

    public function testValidEmptyCsvIsARealZeroDetectionResponse(): void
    {
        $client = static::createClient();
        $this->configure(self::HEADER);
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('empty', $data['status']);
        self::assertSame(0, $data['count']);
        self::assertSame('VIIRS_NOAA20_NRT', $data['source']);
        self::assertNull($data['latest_detection_at']);
        self::assertNotNull($data['fetched_at']);
    }

    public function testMalformedProviderBodyIsNotAnEmptySnapshot(): void
    {
        $client = static::createClient();
        $this->configure('<html>upstream unavailable</html>');
        $client->request('GET', '/api/firms/statistics');
        self::assertResponseStatusCodeSame(503);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $data['status']);
        self::assertNull($data['total_fires']);
        self::assertStringNotContainsString('upstream unavailable', (string) $client->getResponse()->getContent());
    }

    public function testStaleAcquisitionDoesNotAppearAsCurrentDetection(): void
    {
        $client = static::createClient();
        $this->configure(self::HEADER."42.5,-8.2,345.1,0.4,0.4,2026-12-20,631,N20,VIIRS,n,2.0NRT,290.5,15.3,D\n");
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseStatusCodeSame(503);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('stale', $data['status']);
        self::assertNull($data['count']);
    }

    public function testCurrentDetectionUsesUtcTimestampAndDeduplicatesRepeatedRows(): void
    {
        $client = static::createClient();
        $row = "42.5,-8.2,345.1,0.4,0.4,2027-01-01,631,N20,VIIRS,n,2.0NRT,290.5,15.3,D\n";
        $this->configure(self::HEADER.$row.$row);
        $client->request('GET', '/api/firms/hotspots');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('available', $data['status']);
        self::assertSame(1, $data['count']);
        self::assertCount(1, $data['fires']);
        self::assertSame('2027-01-01T06:31:00+00:00', $data['latest_detection_at']);
        self::assertSame('2027-01-01T06:31:00+00:00', $data['fires'][0]['observed_at']);
    }
}
