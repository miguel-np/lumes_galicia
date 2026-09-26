<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\FirmsServiceInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class FirmsController
{
    public function __construct(
        private FirmsServiceInterface $firmsService,
        private RateLimiterFactory $apiGlobalLimiter,
    ) {
    }

    public function hotspots(Request $request): JsonResponse
    {
        $limiter = $this->apiGlobalLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $fires = $this->firmsService->fetchActiveFires();

        return new JsonResponse([
            'count' => count($fires),
            'fires' => $fires,
        ]);
    }

    public function statistics(Request $request): JsonResponse
    {
        $limiter = $this->apiGlobalLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        $stats = $this->firmsService->getStatistics();

        return new JsonResponse($stats);
    }
}
