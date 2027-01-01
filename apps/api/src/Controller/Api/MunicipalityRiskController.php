<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class MunicipalityRiskController
{
    private const OFFICIAL_SOURCE = 'https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi';

    public function __construct(private RateLimiterFactory $apiGlobalLimiter)
    {
    }

    public function list(Request $request): JsonResponse
    {
        $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        // Local estimates do not establish official IRDI, valid municipal boundaries or freshness.
        // Never substitute synthetic polygons or a low/zero risk for missing authoritative data.
        return new JsonResponse([
            'status' => 'unavailable',
            'items' => [],
            'official_source' => self::OFFICIAL_SOURCE,
        ], Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
    }
}
