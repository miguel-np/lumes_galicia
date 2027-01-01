<?php

declare(strict_types=1);

namespace App\Service;

interface FirmsServiceInterface
{
    /** @return list<array{latitude: float, longitude: float, satellite: string, confidence: string, observed_at: string, detection_id: string, frp: float, ...<string, string|float>}> */
    public function fetchActiveFires(int $daysBack = 1): array;

    /** @return array{total_fires: int, high_confidence: int, satellites: array<string, int>, latest_detection_at: ?string} */
    public function getStatistics(int $daysBack = 1): array;
}
