<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\MunicipalityRisk;
use App\Repository\MunicipalityRiskRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class MunicipalityRiskController
{
    public function __construct(
        private MunicipalityRiskRepository $riskRepository,
        private RateLimiterFactory $apiGlobalLimiter,
    ) {
    }

    private const MUNICIPALITY_COORDS = [
        '15078' => ['lat' => 42.88, 'lng' => -8.54, 'province' => 'A Coruña'],  // Santiago
        '15030' => ['lat' => 43.37, 'lng' => -8.40, 'province' => 'A Coruña'],  // A Coruña
        '36057' => ['lat' => 42.23, 'lng' => -8.71, 'province' => 'Pontevedra'], // Vigo
        '32054' => ['lat' => 42.34, 'lng' => -7.86, 'province' => 'Ourense'],   // Ourense
        '27028' => ['lat' => 43.01, 'lng' => -7.56, 'province' => 'Lugo'],       // Lugo
    ];

    private const DEFAULT_PROVINCE = 'Galicia';

    public function list(Request $request): JsonResponse
    {
        $limiter = $this->apiGlobalLimiter->create($request->getClientIp());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Demasiadas solicitudes', 'retry_after' => $limit->getRetryAfter()->getTimestamp()],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        $risks = $this->riskRepository->findAllOrderedByRisk();

        $items = array_map(function (MunicipalityRisk $risk): array {
            $code      = $risk->getMunicipalityCode();
            $irdi      = $risk->getIrdiScore();
            $riskLevel = $irdi > 0.7 ? 'extremo' : ($irdi > 0.5 ? 'alto' : ($irdi > 0.3 ? 'moderado' : 'bajo'));
            $coords    = self::MUNICIPALITY_COORDS[$code] ?? ['lat' => 42.8, 'lng' => -7.8, 'province' => self::DEFAULT_PROVINCE];

            $delta  = 0.08;
            $bounds = [
                [$coords['lat'] - $delta, $coords['lng'] - $delta],
                [$coords['lat'] + $delta, $coords['lng'] - $delta],
                [$coords['lat'] + $delta, $coords['lng'] + $delta],
                [$coords['lat'] - $delta, $coords['lng'] + $delta],
                [$coords['lat'] - $delta, $coords['lng'] - $delta],
            ];

            return [
                'municipalityId' => $code,
                'name'           => $risk->getMunicipalityName(),
                'province'       => $coords['province'],
                'riskLevel'      => $riskLevel,
                'activeFires'    => 0,
                'fireDensity'    => $risk->getFireHistoryScore(),
                'coordinates'    => $bounds,
            ];
        }, $risks);

        return new JsonResponse($items);
    }
}
