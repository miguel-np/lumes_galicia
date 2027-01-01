<?php

declare(strict_types=1);

namespace App\Tests\Functional;

class HealthEndpointTest extends IsolatedWebTestCase
{
    public function testItReturnsJsonContentType(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testItReturnsServiceStatuses(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('timestamp', $data);
        $this->assertArrayHasKey('services', $data);

        $this->assertIsArray($data['services']);
        $this->assertArrayHasKey('database', $data['services']);
        $this->assertArrayHasKey('redis', $data['services']);
        $this->assertArrayHasKey('google_vision', $data['services']);
        $this->assertArrayHasKey('aws_rekognition', $data['services']);
        $this->assertArrayHasKey('hive_moderation', $data['services']);

        foreach ($data['services'] as $name => $service) {
            $this->assertIsArray($service, "Service '{$name}' should be an array");
            $this->assertArrayHasKey('status', $service, "Service '{$name}' should have a status key");
            $this->assertContains($service['status'], ['healthy', 'degraded', 'unhealthy', 'not_checked']);
        }
    }

    public function testItReturnsHealthyStatusWhenDatabaseIsUp(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $content = (string) $client->getResponse()->getContent();

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $this->assertSame('healthy', $data['services']['database']['status']);
    }

    public function testItHandlesDegradedServiceGracefully(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $content = (string) $client->getResponse()->getContent();

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $this->assertNotNull($data['timestamp']);
        $this->assertIsString($data['timestamp']);

        $hasUnhealthy = false;
        foreach ($data['services'] as $service) {
            if ('unhealthy' === $service['status']) {
                $hasUnhealthy = true;
                if (isset($service['message'])) {
                    $this->assertIsString($service['message']);
                }
            }
        }

        if ($hasUnhealthy) {
            self::assertResponseStatusCodeSame(503);
            $this->assertSame('degraded', $data['status']);
        } else {
            $this->assertSame('healthy', $data['status']);
        }
    }

    public function testItReturnsValidTimestampFormat(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $content = (string) $client->getResponse()->getContent();

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['timestamp'],
            'Timestamp should be in ISO 8601 format',
        );
    }

    public function testHealthClaimsOnlyCoreReadinessWithoutExternalProviderCalls(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('core_readiness', $data['scope']);
        self::assertSame('healthy', $data['services']['database']['status']);
        self::assertSame('healthy', $data['services']['redis']['status']);
        foreach (['google_vision', 'aws_rekognition', 'hive_moderation'] as $optional) {
            self::assertSame('not_checked', $data['services'][$optional]['status']);
            self::assertArrayNotHasKey('message', $data['services'][$optional]);
        }
    }
}
