<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Geocoding;

use App\Service\Geocoding\GeocodingService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GeocodingServiceTest extends TestCase
{
    public function testItResolvesCoordinatesToMunicipality(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'address' => [
                'municipality' => 'Santiago de Compostela',
                'state' => 'A Coruña',
            ],
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new GeocodingService($httpClient);

        $result = $service->resolve(42.8806, -8.5444);

        $this->assertSame('Santiago de Compostela', $result['municipality']);
        $this->assertSame('A Coruña', $result['province']);
    }

    public function testItReturnsEmptyOnApiFailure(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willThrowException(new \RuntimeException('Network error'));

        $service = new GeocodingService($httpClient);

        $result = $service->resolve(42.8806, -8.5444);

        $this->assertSame('', $result['municipality']);
        $this->assertSame('', $result['province']);
    }

    public function testItRespectsRateLimit(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'address' => [
                'municipality' => 'Ourense',
                'state' => 'Ourense',
            ],
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $times = [];
        $httpClient->expects(self::exactly(2))->method('request')->willReturnCallback(
            static function () use (&$times, $response): ResponseInterface {
                $times[] = microtime(true);

                return $response;
            },
        );

        $service = new GeocodingService($httpClient);

        $service->resolve(42.3360, -7.8635);
        $service->resolve(43.3715, -8.3960);
        $this->assertGreaterThanOrEqual(1.0, $times[1] - $times[0]);
    }

    public function testItHandlesMissingAddressFields(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'address' => [],
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new GeocodingService($httpClient);

        $result = $service->resolve(42.0, -7.0);

        $this->assertSame('', $result['municipality']);
        $this->assertSame('', $result['province']);
    }

    public function testItFallsBackToCityWhenMunicipalityMissing(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'address' => [
                'city' => 'Vigo',
                'province' => 'Pontevedra',
            ],
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new GeocodingService($httpClient);

        $result = $service->resolve(42.2406, -8.7207);

        $this->assertSame('Vigo', $result['municipality']);
    }

    public function testItFallsBackToRegionWhenStateAndProvinceMissing(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'address' => [
                'town' => 'Ribadeo',
                'region' => 'Provincia de Lugo',
            ],
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new GeocodingService($httpClient);

        $result = $service->resolve(43.5370, -7.0415);

        $this->assertSame('Ribadeo', $result['municipality']);
        $this->assertSame('Provincia de Lugo', $result['province']);
    }
}
