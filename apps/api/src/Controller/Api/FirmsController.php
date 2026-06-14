<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\FirmsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

final readonly class FirmsController
{
    public function __construct(
        private FirmsService $firmsService,
    ) {
    }

    #[Route('/api/firms/hotspots', methods: ['GET'])]
    public function hotspots(): JsonResponse
    {
        $fires = $this->firmsService->fetchActiveFires();

        return new JsonResponse([
            'count' => count($fires),
            'fires' => $fires,
        ]);
    }

    #[Route('/api/firms/statistics', methods: ['GET'])]
    public function statistics(): JsonResponse
    {
        $stats = $this->firmsService->getStatistics();

        return new JsonResponse($stats);
    }
}
