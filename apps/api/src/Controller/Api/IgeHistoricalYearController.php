<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\IgeHistoricalYearView;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class IgeHistoricalYearController
{
    public function __construct(private IgeHistoricalYearView $history, private RateLimiterFactory $apiGlobalLimiter, private ?LoggerInterface $logger = null, private ClockInterface $clock = new NativeClock('UTC'))
    {
    }

    public function year(Request $request): JsonResponse
    {
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()], Response::HTTP_TOO_MANY_REQUESTS, ['Cache-Control' => 'no-store']);
        }
        $year = $request->query->all()['year'] ?? null;
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        if (!\is_string($year) || 1 !== preg_match('/\A[0-9]{4}\z/', $year) || (int) $year < 2001 || (int) $year >= (int) $now->format('Y')) {
            return new JsonResponse(['error' => 'Año no válido'], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store']);
        }

        try {
            $view = $this->history->view((int) $year, $now);
        } catch (\Throwable) {
            $this->logger?->warning('IGE historical document could not be read');
            $view = $this->history->emptyView((int) $year, $now, 'unavailable');
        }
        $status = match ($view['status']) {
            'available' => Response::HTTP_OK,
            'revision_conflict' => Response::HTTP_CONFLICT,
            default => Response::HTTP_SERVICE_UNAVAILABLE,
        };

        return new JsonResponse($view, $status, ['Cache-Control' => 'no-store']);
    }
}
