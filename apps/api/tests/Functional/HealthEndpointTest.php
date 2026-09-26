<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class HealthEndpointTest extends WebTestCase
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

        /** @var array{status: string, timestamp: string, services: array} $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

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
            $this->assertContains($service['status'], ['healthy', 'degraded', 'unhealthy']);
        }
    }

    public function testItReturnsHealthyStatusWhenDatabaseIsUp(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $content = (string) $client->getResponse()->getContent();

        /** @var array{status: string, services: array} $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('healthy', $data['services']['database']['status']);
    }

    public function testItHandlesDegradedServiceGracefully(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        $content = (string) $client->getResponse()->getContent();

        /** @var array{status: string, timestamp: string, services: array} $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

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

        /** @var array{timestamp: string} $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['timestamp'],
            'Timestamp should be in ISO 8601 format',
        );
    }
}


