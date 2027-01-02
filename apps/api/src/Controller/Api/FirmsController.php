<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\FirmsSnapshotStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/** @phpstan-import-type SnapshotView from FirmsSnapshotStore */
final readonly class FirmsController
{
    public function __construct(
        private FirmsSnapshotStore $store,
        private RateLimiterFactory $apiGlobalLimiter,
        private ?LoggerInterface $logger = null,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    public function hotspots(Request $request): JsonResponse
    {
        if (null !== $response = $this->checkLimit($request)) {
            return $response;
        }
        $view = $this->view();

        return new JsonResponse($view + $this->metadata(), null === $view['count'] ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    public function history(Request $request): JsonResponse
    {
        if (null !== $response = $this->checkLimit($request)) {
            return $response;
        }

        $headers = ['Cache-Control' => 'no-store'];
        $query = $request->query->all();
        $latitude = self::coordinate($query['lat'] ?? null, 41, 44);
        $longitude = self::coordinate($query['lon'] ?? null, -9.5, -6.5);
        if (null === $latitude || null === $longitude) {
            return new JsonResponse(['status' => 'invalid_coordinates'], Response::HTTP_BAD_REQUEST, $headers);
        }

        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));

        try {
            $result = $this->store->nearbyHistory($latitude, $longitude, $now);
        } catch (\Throwable) {
            $this->logger?->warning('Nearby FIRMS history could not be read');

            return new JsonResponse(['status' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE, $headers);
        }

        return new JsonResponse($result + [
            'status' => 'available',
            'window_end' => $now->format(\DATE_ATOM),
            'window_hours' => 72,
            'radius_m' => 15000,
        ] + $this->metadata(), Response::HTTP_OK, $headers);
    }

    private static function coordinate(mixed $raw, float $min, float $max): ?float
    {
        if (!is_string($raw) || 1 !== preg_match('/\A-?[0-9]{1,2}\.[0-9]{2}\z/', $raw)) {
            return null;
        }
        $value = (float) $raw;

        return $value >= $min && $value <= $max ? $value : null;
    }

    public function statistics(Request $request): JsonResponse
    {
        if (null !== $response = $this->checkLimit($request)) {
            return $response;
        }
        $view = $this->view();
        $high = null;
        $satellites = [];
        if (null !== $view['count']) {
            $high = 0;
            foreach ($view['fires'] as $fire) {
                if ('h' === $fire['confidence']) {
                    ++$high;
                }
                $sat = $fire['satellite'];
                $satellites[$sat] = ($satellites[$sat] ?? 0) + 1;
            }
        }
        $status = null === $view['count'] ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK;
        $total = $view['count'];
        unset($view['fires'], $view['count']);

        return new JsonResponse($view + $this->metadata() + ['total_detections' => $total, 'total_fires' => $total, 'high_confidence' => $high, 'satellites' => $satellites], $status, ['Cache-Control' => 'no-store']);
    }

    /** @return array<string,string|int> */
    private function metadata(): array
    {
        return [
            'provider' => 'NASA FIRMS',
            'metric' => 'satellite_thermal_detections',
            'snapshot_max_age_seconds' => FirmsSnapshotStore::SNAPSHOT_MAX_AGE_SECONDS,
            'meaning' => 'Satellite thermal detections, not confirmed wildfires; absence of detections does not prove absence of fire.',
        ];
    }

    /** @return SnapshotView */
    private function view(): array
    {
        try {
            return $this->store->view(1, $this->clock->now());
        } catch (\Throwable) {
            $this->logger?->warning('FIRMS snapshot could not be read');

            return $this->store->unavailableView();
        }
    }

    private function checkLimit(Request $request): ?JsonResponse
    {
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return null;
    }
}
