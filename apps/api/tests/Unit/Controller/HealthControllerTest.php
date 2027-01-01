<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\Api\HealthController;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class HealthControllerTest extends TestCase
{
    public function testCoreFailureIsSanitizedAndNotReady(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willThrowException(new \RuntimeException('synthetic-sensitive-dsn'));
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $limiter = new RateLimiterFactory(['id' => 'health_test', 'policy' => 'fixed_window', 'limit' => 10, 'interval' => '1 minute'], new InMemoryStorage());
        $controller = new HealthController($em, $limiter, 'redis://127.0.0.1:1');
        $response = $controller->check(Request::create('/api/health'));
        self::assertSame(503, $response->getStatusCode());
        $body = (string) $response->getContent();
        self::assertStringNotContainsString('synthetic-sensitive-dsn', $body);
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('degraded', $data['status']);
        self::assertSame(['status' => 'unhealthy'], $data['services']['database']);
        self::assertSame(['status' => 'unhealthy'], $data['services']['redis']);
        self::assertSame(['status' => 'not_checked'], $data['services']['google_vision']);
    }
}
