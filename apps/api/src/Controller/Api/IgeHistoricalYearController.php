<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\IgeHistoricalYearView;
use App\Service\OfficialData\IgeHistoricalSeriesView;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class IgeHistoricalYearController
{
    public function __construct(private IgeHistoricalYearView $history, private IgeHistoricalSeriesView $series, private RateLimiterFactory $apiGlobalLimiter, private ?LoggerInterface $logger = null, private ClockInterface $clock = new NativeClock('UTC'))
    {
    }

    public function year(Request $request): JsonResponse
    {
        if (null !== $response = $this->rateLimit($request)) {
            return $response;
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

    public function series(Request $request): JsonResponse
    {
        if (null !== $response = $this->rateLimit($request)) {
            return $response;
        }
        $query = $request->query->all();
        $from = $query['from'] ?? null;
        $to = $query['to'] ?? null;
        $region = $query['region'] ?? null;
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        if (!\is_string($from) || !\is_string($to) || !\is_string($region) || 1 !== preg_match('/\A[0-9]{4}\z/', $from) || 1 !== preg_match('/\A[0-9]{4}\z/', $to) || (int) $from < 2001 || (int) $to < (int) $from || (int) $to - (int) $from >= 30 || (int) $to >= (int) $now->format('Y') || !IgeHistoricalSeriesView::supportsRegion($region)) {
            return new JsonResponse(['error' => 'Selección histórica no válida'], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store']);
        }

        try {
            $view = $this->series->series((int) $from, (int) $to, $region, $now);
        } catch (\Throwable) {
            $this->logger?->warning('IGE historical comparison could not be read');

            return new JsonResponse(['status' => 'unavailable', 'years' => null], Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse($view, 'unavailable' === $view['status'] ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    private function rateLimit(Request $request): ?JsonResponse
    {
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()], Response::HTTP_TOO_MANY_REQUESTS, ['Cache-Control' => 'no-store']);
        }

        return null;
    }
}
