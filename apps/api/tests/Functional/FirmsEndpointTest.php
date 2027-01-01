<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Repository\FirmsSnapshotStore;
use App\Service\CircuitBreakerInterface;
use App\Service\FirmsIngestionService;
use App\Service\FirmsService;

class FirmsEndpointTest extends IsolatedWebTestCase
{
    private function mockFirmsService(bool $available = true): FirmsService
    {
        $httpClient = $this->createMock(\Symfony\Contracts\HttpClient\HttpClientInterface::class);
        $circuitBreaker = $this->createMock(CircuitBreakerInterface::class);

        $circuitBreaker->method('isAvailable')->willReturn($available);
        $response = $this->createMock(\Symfony\Contracts\HttpClient\ResponseInterface::class);
        $response->method('getContent')->willReturn("latitude,longitude,acq_date,acq_time,satellite,confidence,frp\n");
        $httpClient->method('request')->willReturn($response);

        return new FirmsService($httpClient, $circuitBreaker, $available ? 'synthetic-only' : '');
    }

    private function ingest(bool $available = true): void
    {
        /** @var FirmsSnapshotStore $store */
        $store = static::getContainer()->get(FirmsSnapshotStore::class);
        (new FirmsIngestionService($this->mockFirmsService($available), $store))->ingest();
    }

    public function testItReturnsHotspotsStructure(): void
    {
        $client = static::createClient();

        $this->ingest();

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

        $this->ingest();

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

    public function testItReportsUnavailableWithoutApiKey(): void
    {
        $client = static::createClient();

        $this->ingest(false);

        $client->request('GET', '/api/firms/hotspots');

        self::assertResponseStatusCodeSame(503);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNull($data['count']);
        $this->assertSame('unavailable', $data['status']);
        $this->assertEmpty($data['fires']);
    }
}
