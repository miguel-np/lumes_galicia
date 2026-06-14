<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\MunicipalityRisk;
use App\Repository\MunicipalityRiskRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

final readonly class MunicipalityRiskController
{
    public function __construct(
        private MunicipalityRiskRepository $riskRepository,
    ) {
    }

    #[Route('/api/municipalities/risks', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $risks = $this->riskRepository->findAllOrderedByRisk();

        $items = array_map(static function (MunicipalityRisk $risk): array {
            $irdi = $risk->getIrdiScore();
            $riskLevel = $irdi > 0.7 ? 'extremo' : ($irdi > 0.4 ? 'moderado' : 'bajo');

            return [
                'municipalityId' => $risk->getMunicipalityCode(),
                'name'           => $risk->getMunicipalityName(),
                'province'       => '',
                'riskLevel'      => $riskLevel,
                'activeFires'    => 0,
                'fireDensity'    => $risk->getFireHistoryScore(),
                'coordinates'    => [
                    [$risk->getIrdiScore(), $risk->getFireHistoryScore()],
                ],
            ];
        }, $risks);

        return new JsonResponse($items);
    }
}
