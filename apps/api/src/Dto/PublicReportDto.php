<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\CitizenReport;

final readonly class PublicReportDto
{
    private const int GRID_DECIMALS = 2;

    /** @return array<string, mixed> */
    public static function fromEntity(CitizenReport $report, string $severity, string $status): array
    {
        $geo = $report->getResolvedLocation();

        return [
            'id' => $report->getId()->toRfc4122(),
            'latitude' => round($report->getReportedLatitude(), self::GRID_DECIMALS),
            'longitude' => round($report->getReportedLongitude(), self::GRID_DECIMALS),
            'locationApproximate' => true,
            'locationGridDegrees' => 0.01,
            'severity' => $severity,
            'status' => $status,
            'description' => $report->getPublicDescription() ?? '',
            'photoUrl' => $report->getPublishedPhotoUrl(),
            'thumbnailUrl' => null,
            'municipality' => $geo['municipality'],
            'province' => $geo['province'],
            'locationSource' => $geo['source_version'],
            'createdAt' => $report->getCreatedAt()->format('c'),
            'updatedAt' => $report->getUpdatedAt()->format('c'),
            'addressDescription' => null,
            'reporterName' => null,
        ];
    }
}
