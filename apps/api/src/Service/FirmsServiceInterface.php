<?php

declare(strict_types=1);

namespace App\Service;

interface FirmsServiceInterface
{
    /** @return list<array<string, mixed>> */
    public function fetchActiveFires(int $daysBack = 1): array;

    public function updateMunicipalityRisksFromFirms(): int;

    /** @return array{total_fires: int, high_confidence: int, satellites: array<string, int>} */
    public function getStatistics(int $daysBack = 1): array;
}


