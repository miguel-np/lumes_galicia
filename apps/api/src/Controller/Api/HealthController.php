<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class HealthController
{
    private const OPTIONAL_SERVICES = [
        'google_vision' => ['status' => 'not_checked'],
        'aws_rekognition' => ['status' => 'not_checked'],
        'hive_moderation' => ['status' => 'not_checked'],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private RateLimiterFactory $apiGlobalLimiter,
        private string $redisUrl = 'redis://127.0.0.1:6379',
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function check(Request $request): JsonResponse
    {
        try {
            $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
            if (!$limit->isAccepted()) {
                return new JsonResponse(
                    ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                    Response::HTTP_TOO_MANY_REQUESTS,
                    ['Cache-Control' => 'no-store'],
                );
            }
        } catch (\Throwable) {
            $this->logger?->warning('Health rate limiter unavailable.');

            return $this->response([
                'database' => ['status' => 'not_checked'],
                'redis' => ['status' => 'not_checked'],
                'rate_limiter' => ['status' => 'unhealthy'],
            ], false);
        }

        $database = $this->checkDatabase();
        $redis = $this->checkRedis();

        return $this->response([
            'database' => ['status' => $database ? 'healthy' : 'unhealthy'],
            'redis' => ['status' => $redis ? 'healthy' : 'unhealthy'],
            'rate_limiter' => ['status' => 'healthy'],
        ], $database && $redis);
    }

    /** @param array<string, array{status: string}> $core */
    private function response(array $core, bool $ready): JsonResponse
    {
        return new JsonResponse([
            'scope' => 'core_readiness',
            'status' => $ready ? 'healthy' : 'degraded',
            'timestamp' => (new \DateTimeImmutable())->format('c'),
            'services' => $core + self::OPTIONAL_SERVICES,
        ], $ready ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
    }

    private function checkDatabase(): bool
    {
        try {
            return 1 === (int) $this->entityManager->getConnection()->fetchOne('SELECT 1');
        } catch (\Throwable) {
            $this->logger?->warning('Database readiness check failed.');

            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            $redis = RedisAdapter::createConnection($this->redisUrl, [
                'class' => \Redis::class,
                'timeout' => 1,
                'read_timeout' => 1,
                'lazy' => false,
                'persistent' => 0,
            ]);
            if (!$redis instanceof \Redis) {
                return false;
            }

            try {
                return in_array($redis->ping(), [true, 'PONG', '+PONG'], true);
            } finally {
                $redis->close();
            }
        } catch (\Throwable) {
            $this->logger?->warning('Redis readiness check failed.');

            return false;
        }
    }
}
