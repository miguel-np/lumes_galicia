<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\CircuitBreakerInterface;
use App\Service\FirmsService;
use App\Service\FirmsUnavailableException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class FirmsServiceTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private CircuitBreakerInterface&MockObject $circuitBreaker;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
    }

    public function testFetchActiveFiresIsUnavailableWhenNoApiKey(): void
    {
        $this->httpClient->expects(self::never())->method('request');
        $this->circuitBreaker->expects($this->never())
            ->method('isAvailable');

        $service = new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            '',
        );

        $this->expectException(FirmsUnavailableException::class);
        $service->fetchActiveFires();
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
            'test-api-key',
            clock: new MockClock('2026-06-13T15:00:00Z'),
        );

        $this->expectException(FirmsUnavailableException::class);
        $service->fetchActiveFires();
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
        $this->assertSame('1430', $result[0]['acq_time']);
    }

    public function testEmptyBodyIsNotAValidEmptyCsv(): void
    {
        $service = $this->buildServiceWithKey();
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('parseCsv');
        $method->setAccessible(true);

        // @var list<array<string, mixed>> $result
        $this->expectException(\UnexpectedValueException::class);
        $method->invoke($service, '');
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

        $this->assertEmpty($result);
    }

    public function testGetStatisticsWithSampleFireData(): void
    {
        $csv = "latitude,longitude,brightness,scan_track,acq_date,acq_time,satellite,confidence,version,bright_t31,frp,daynight\n"
            ."42.5,-8.2,345.1,1.2,2026-06-13,1430,NOAA-20,h,2.0NRT,290.5,15.3,D\n"
            ."43.1,-7.8,320.4,1.1,2026-06-13,1435,NOAA-20,n,2.0NRT,285.2,8.7,D\n"
            ."41.9,-9.1,310.2,1.0,2026-06-13,1420,N20,h,2.0NRT,288.9,22.1,D\n";

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getContent')->willReturn($csv);

        $this->circuitBreaker->method('isAvailable')->willReturn(true);
        $this->httpClient->method('request')->willReturn($response);

        $service = new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            'test-api-key',
            clock: new MockClock('2026-06-13T15:00:00Z'),
        );

        $stats = $service->getStatistics();

        $this->assertSame(3, $stats['total_fires']);
        $this->assertSame(2, $stats['high_confidence']);
        $this->assertArrayHasKey('NOAA-20', $stats['satellites']);
        $this->assertSame(['NOAA-20' => 3], $stats['satellites']);
    }

    public function testProviderFailureNeverLogsAuthenticatedUrlOrReportsZero(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(true);
        $this->circuitBreaker->expects(self::once())->method('recordFailure');
        $this->circuitBreaker->expects(self::never())->method('recordSuccess');
        $this->httpClient->expects(self::once())->method('request')->willThrowException(new \RuntimeException('synthetic URL with test-api-key'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::callback(static fn (string $message): bool => !str_contains($message, 'test-api-key')),
            self::callback(static fn (array $context): bool => !str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'test-api-key')),
        );
        $service = new FirmsService($this->httpClient, $this->circuitBreaker, 'test-api-key', $logger);
        $this->expectException(FirmsUnavailableException::class);
        $service->fetchActiveFires();
    }

    public function testInvalidDayRangeDoesNotRequestProvider(): void
    {
        $this->httpClient->expects(self::never())->method('request');
        $this->expectException(\InvalidArgumentException::class);
        $this->buildServiceWithKey()->fetchActiveFires(6);
    }

    private function buildServiceWithKey(): FirmsService
    {
        return new FirmsService(
            $this->httpClient,
            $this->circuitBreaker,
            'test-api-key',
            clock: new MockClock('2026-06-13T15:00:00Z'),
        );
    }
}
