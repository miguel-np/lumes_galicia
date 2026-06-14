<?php

declare(strict_types=1);

namespace App\Controller\Api;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Redis;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

class HealthController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    #[Route('/api/health', methods: ['GET'])]
    public function check(): JsonResponse
    {
        $services = [
            'database'        => $this->checkDatabase(),
            'redis'           => $this->checkRedis(),
            'google_vision'   => $this->checkExternalService('https://vision.googleapis.com'),
            'aws_rekognition' => $this->checkExternalService('https://rekognition.eu-west-1.amazonaws.com'),
            'hive_moderation' => $this->checkExternalService('https://api.thehive.ai'),
        ];

        $allHealthy = true;
        $status     = Response::HTTP_OK;

        foreach ($services as $check) {
            if ($check['status'] === 'unhealthy') {
                $allHealthy = false;
                $status     = Response::HTTP_SERVICE_UNAVAILABLE;

                break;
            }
        }

        return new JsonResponse([
            'status'    => $allHealthy ? 'healthy' : 'degraded',
            'timestamp' => (new DateTimeImmutable())->format('c'),
            'services'  => $services,
        ], $status);
    }

    /**
     * @return array{status: string, message?: string}
     */
    private function checkDatabase(): array
    {
        try {
            $connection = $this->entityManager->getConnection();
            $connection->executeQuery('SELECT 1');

            return ['status' => 'healthy'];
        } catch (Throwable $e) {
            return [
                'status'  => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{status: string, message?: string}
     */
    private function checkRedis(): array
    {
        try {
            $redis = new Redis();

            $redisUrl = $_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379';
            $parsed   = parse_url($redisUrl);

            $host = $parsed['host'] ?? '127.0.0.1';
            $port = (int)($parsed['port'] ?? 6379);

            $connected = $redis->connect($host, $port, 2);

            if (!$connected) {
                return ['status' => 'unhealthy', 'message' => 'Connection refused'];
            }

            $redis->ping();

            return ['status' => 'healthy'];
        } catch (Throwable $e) {
            return [
                'status'  => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{status: string, message?: string}
     */
    private function checkExternalService(string $url): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 5,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode >= 200 && $statusCode < 500) {
                return ['status' => 'healthy'];
            }

            return [
                'status'  => 'degraded',
                'message' => "HTTP {$statusCode}",
            ];
        } catch (Throwable $e) {
            return [
                'status'  => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }
}
