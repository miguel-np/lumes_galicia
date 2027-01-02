<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\OfficialData\XuntaRuralFeedSnapshot;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class XuntaRuralFeedController
{
    public function __construct(private XuntaRuralFeedSnapshot $snapshot, private RateLimiterFactory $apiGlobalLimiter)
    {
    }

    public function notices(Request $request): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store'];
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['status' => 'rate_limited'], Response::HTTP_TOO_MANY_REQUESTS, $headers);
        }

        try {
            $latest = $this->snapshot->current();
        } catch (\Throwable) {
            $latest = null;
        }

        if (null === $latest) {
            return new JsonResponse(['status' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE, $headers);
        }

        return new JsonResponse([
            'status' => 'available',
            'coverage' => $latest['coverage'],
            'retrieved_at' => $latest['retrieved_at'],
            'candidates' => $latest['candidates'],
        ], Response::HTTP_OK, $headers);
    }
}
