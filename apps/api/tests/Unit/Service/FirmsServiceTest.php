<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\MunicipalityRiskRepository;
use App\Service\CircuitBreakerInterface;
use App\Service\FirmsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class FirmsServiceTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private CircuitBreakerInterface&MockObject $circuitBreaker;
    private MunicipalityRiskRepository&MockObject $riskRepository;
    private EntityManagerInterface&MockObject $entityManager;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
        $this->riskRepository = $this->createMock(MunicipalityRiskRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
    }

    public function testFetchActiveFiresReturnsEmptyArrayWhenNoApiKey(): void
    {
        $this->circuitBreaker->expects($this->never())
            ->method('isAvailable');

        $service = new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            $this->entityManager,
            '',
        );

        $result = $service->fetchActiveFires();

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testCircuitBreakerPreventsApiCallWhenOpen(): void
    {
        $this->circuitBreaker->method('isAvailable')
            ->willReturn(false);

        $this->httpClient->expects($this->never())
            ->method('request');

        $service = new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            $this->entityManager,
            'test-api-key',
        );

        $result = $service->fetchActiveFires();

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testCsvParsingWithValidData(): void
    {
        $csv = "latitude,longitude,brightness,scan_track,acq_date,acq_time,satellite,confidence,version,bright_t31,frp,daynight\n"
            ."42.5,-8.2,345.1,1.2,2026-06-13,1430,NOAA-20,h,2.0NRT,290.5,15.3,D\n"
            ."43.1,-7.8,320.4,1.1,2026-06-13,1435,NOAA-20,n,2.0NRT,285.2,8.7,D\n"
            ."41.9,-9.1,310.2,1.0,2026-06-13,1420,NOAA-20,h,2.0NRT,288.9,22.1,D\n";

        $service = $this->buildServiceWithKey();

        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseCsv');
        $method->setAccessible(true);

        /** @var list<array<string, mixed>> $result */
        $result = $method->invoke($service, $csv);

        $this->assertCount(3, $result);
        $this->assertSame(42.5, $result[0]['latitude']);
        $this->assertSame(-8.2, $result[0]['longitude']);
        $this->assertSame('h', $result[0]['confidence']);
        $this->assertSame('NOAA-20', $result[0]['satellite']);
        $this->assertSame('D', $result[0]['daynight']);
    }

    public function testEmptyCsvReturnsEmptyArray(): void
    {
        $service = $this->buildServiceWithKey();
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseCsv');
        $method->setAccessible(true);

        /** @var list<array<string, mixed>> $result */
        $result = $method->invoke($service, '');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testHeadersOnlyCsvReturnsEmptyArray(): void
    {
        $csv = "latitude,longitude,brightness,scan_track,acq_date,acq_time,satellite,confidence,version,bright_t31,frp,daynight\n";

        $service = $this->buildServiceWithKey();
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseCsv');
        $method->setAccessible(true);

        /** @var list<array<string, mixed>> $result */
        $result = $method->invoke($service, $csv);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetStatisticsWithSampleFireData(): void
    {
        $csv = "latitude,longitude,brightness,scan_track,acq_date,acq_time,satellite,confidence,version,bright_t31,frp,daynight\n"
            ."42.5,-8.2,345.1,1.2,2026-06-13,1430,NOAA-20,h,2.0NRT,290.5,15.3,D\n"
            ."43.1,-7.8,320.4,1.1,2026-06-13,1435,NOAA-20,n,2.0NRT,285.2,8.7,D\n"
            ."41.9,-9.1,310.2,1.0,2026-06-13,1420,Terra,h,2.0NRT,288.9,22.1,D\n";

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getContent')->willReturn($csv);

        $this->circuitBreaker->method('isAvailable')->willReturn(true);
        $this->httpClient->method('request')->willReturn($response);

        $service = new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            $this->entityManager,
            'test-api-key',
        );

        $stats = $service->getStatistics();

        $this->assertSame(3, $stats['total_fires']);
        $this->assertSame(2, $stats['high_confidence']);
        $this->assertArrayHasKey('NOAA-20', $stats['satellites']);
        $this->assertArrayHasKey('Terra', $stats['satellites']);
        $this->assertSame(2, $stats['satellites']['NOAA-20']);
        $this->assertSame(1, $stats['satellites']['Terra']);
    }

    private function buildServiceWithKey(): FirmsService
    {
        return new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            $this->entityManager,
            'test-api-key',
        );
    }
}
