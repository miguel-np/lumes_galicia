<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\MunicipalityRiskRepository;
use App\Service\CircuitBreakerInterface;
use App\Service\MeteoGaliciaService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class MeteoGaliciaServiceTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private CircuitBreakerInterface&MockObject $circuitBreaker;
    private MunicipalityRiskRepository&MockObject $riskRepository;

    protected function setUp(): void
    {
        $this->httpClient     = $this->createMock(HttpClientInterface::class);
        $this->circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
        $this->riskRepository = $this->createMock(MunicipalityRiskRepository::class);
    }

    public function testItReturnsDefaultConditionsWhenNoApiKey(): void
    {
        $this->circuitBreaker->expects($this->never())
            ->method('isAvailable');

        $service = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            '',
        );

        $result = $service->getCurrentConditions(42.88, -8.54);

        $this->assertSame([
            'temperature' => 20.0,
            'humidity' => 60.0,
            'windSpeed' => 10.0,
            'windDirection' => 0.0,
            'precipitation' => 0.0,
        ], $result);
    }

    public function testItCalculatesHighFireRiskForHotDryWindyWeather(): void
    {
        $service  = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('calculateFireRiskFromWeather');
        $method->setAccessible(true);

        $highRisk = $method->invoke($service, [
            'temperature' => 38.0,
            'humidity' => 15.0,
            'windSpeed' => 50.0,
            'windDirection' => 120.0,
            'precipitation' => 0.0,
        ]);

        $this->assertGreaterThan(0.8, $highRisk);
    }

    public function testItCalculatesLowFireRiskForCoolHumidRainyWeather(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('calculateFireRiskFromWeather');
        $method->setAccessible(true);

        $lowRisk = $method->invoke($service, [
            'temperature' => 12.0,
            'humidity' => 90.0,
            'windSpeed' => 5.0,
            'windDirection' => 200.0,
            'precipitation' => 8.0,
        ]);

        $this->assertLessThan(0.2, $lowRisk);
    }

    public function testItFallsBackOnApiFailure(): void
    {
        $this->circuitBreaker->method('isAvailable')
            ->willReturn(true);

        $this->httpClient->method('request')
            ->willThrowException(new \RuntimeException('Network error'));

        $this->circuitBreaker->expects($this->once())
            ->method('recordFailure');

        $service = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            'test-api-key',
        );

        $result = $service->getCurrentConditions(43.37, -8.40);

        $this->assertSame([
            'temperature' => 20.0,
            'humidity' => 60.0,
            'windSpeed' => 10.0,
            'windDirection' => 0.0,
            'precipitation' => 0.0,
        ], $result);
    }

    public function testItMapsMunicipalityCodesToCoordinates(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('getMunicipalityCenter');
        $method->setAccessible(true);

        $coords = $method->invoke($service, '15078');

        $this->assertNotNull($coords);
        $this->assertSame(42.88, $coords['lat']);
        $this->assertSame(-8.54, $coords['lng']);
    }

    public function testItReturnsNullForUnknownMunicipalityCode(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('getMunicipalityCenter');
        $method->setAccessible(true);

        $coords = $method->invoke($service, '99999');

        $this->assertNull($coords);
    }

    public function testItParsesForecastResponseWithDay1Format(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('parseForecastResponse');
        $method->setAccessible(true);

        $result = $method->invoke($service, [
            'forecast' => [
                'day1' => [
                    'temperature' => 28.5,
                    'humidity' => 35.0,
                    'windSpeed' => 25.0,
                    'windDirection' => 180.0,
                    'precipitation' => 0.5,
                ],
            ],
        ]);

        $this->assertSame(28.5, $result['temperature']);
        $this->assertSame(35.0, $result['humidity']);
        $this->assertSame(25.0, $result['windSpeed']);
        $this->assertSame(180.0, $result['windDirection']);
        $this->assertSame(0.5, $result['precipitation']);
    }

    public function testItParsesForecastResponseWithIndexedArray(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('parseForecastResponse');
        $method->setAccessible(true);

        $result = $method->invoke($service, [
            'prediction' => [
                [
                    't' => 22.0,
                    'h' => 70.0,
                    'w' => 15.0,
                    'dir' => 90.0,
                    'p' => 0.0,
                ],
            ],
        ]);

        $this->assertSame(22.0, $result['temperature']);
        $this->assertSame(70.0, $result['humidity']);
        $this->assertSame(15.0, $result['windSpeed']);
        $this->assertSame(90.0, $result['windDirection']);
        $this->assertSame(0.0, $result['precipitation']);
    }

    public function testItParsesForecastResponseWithDefaultsForMissingData(): void
    {
        $service    = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
        );
        $reflection = new ReflectionClass($service);
        $method     = $reflection->getMethod('parseForecastResponse');
        $method->setAccessible(true);

        $result = $method->invoke($service, ['forecast' => ['day1' => []]]);

        $this->assertSame(20.0, $result['temperature']);
        $this->assertSame(60.0, $result['humidity']);
        $this->assertSame(10.0, $result['windSpeed']);
        $this->assertSame(0.0, $result['windDirection']);
        $this->assertSame(0.0, $result['precipitation']);
    }

    public function testCircuitBreakerPreventsApiCallWhenOpen(): void
    {
        $this->circuitBreaker->method('isAvailable')
            ->willReturn(false);

        $this->httpClient->expects($this->never())
            ->method('request');

        $service = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            'test-api-key',
        );

        $result = $service->getCurrentConditions(42.23, -8.71);

        $this->assertSame([
            'temperature' => 20.0,
            'humidity' => 60.0,
            'windSpeed' => 10.0,
            'windDirection' => 0.0,
            'precipitation' => 0.0,
        ], $result);
    }

    public function testUpdateClimateScoresReturnsZeroWithEmptyRepository(): void
    {
        $this->riskRepository->method('findAllOrderedByRisk')
            ->willReturn([]);

        $service = new MeteoGaliciaService(
            $this->httpClient,
            $this->circuitBreaker,
            $this->riskRepository,
            'test-api-key',
        );

        $updated = $service->updateClimateScores();

        $this->assertSame(0, $updated);
    }
}
