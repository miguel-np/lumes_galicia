<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\CircuitBreakerInterface;
use App\Service\FirmsService;

class FirmsEndpointTest extends IsolatedWebTestCase
{
    private function mockFirmsService(): FirmsService
    {
        $httpClient = $this->createMock(\Symfony\Contracts\HttpClient\HttpClientInterface::class);
        $circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
        $riskRepo = $this->createMock(\App\Repository\MunicipalityRiskRepository::class);

        $circuitBreaker->method('isAvailable')->willReturn(false);

        return new FirmsService($httpClient, $circuitBreaker, $riskRepo, $this->createMock(\Doctrine\ORM\EntityManagerInterface::class), '');
    }

    public function testItReturnsHotspotsStructure(): void
    {
        $client = static::createClient();

        static::getContainer()->set(\App\Service\FirmsServiceInterface::class, $this->mockFirmsService());

        $client->request('GET', '/api/firms/hotspots');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('count', $data);
        $this->assertArrayHasKey('fires', $data);
        $this->assertIsInt($data['count']);
        $this->assertIsArray($data['fires']);
    }

    public function testItReturnsStatisticsStructure(): void
    {
        $client = static::createClient();

        static::getContainer()->set(\App\Service\FirmsServiceInterface::class, $this->mockFirmsService());

        $client->request('GET', '/api/firms/statistics');

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('total_fires', $data);
        $this->assertArrayHasKey('high_confidence', $data);
        $this->assertArrayHasKey('satellites', $data);
        $this->assertIsInt($data['total_fires']);
        $this->assertIsInt($data['high_confidence']);
        $this->assertIsArray($data['satellites']);
    }

    public function testItWorksWithoutApiKey(): void
    {
        $client = static::createClient();

        static::getContainer()->set(\App\Service\FirmsServiceInterface::class, $this->mockFirmsService());

        $client->request('GET', '/api/firms/hotspots');

        self::assertResponseStatusCodeSame(200);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $data['count']);
        $this->assertEmpty($data['fires']);
    }
}
