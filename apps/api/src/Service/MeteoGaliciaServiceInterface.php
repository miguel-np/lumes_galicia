<?php

declare(strict_types=1);

namespace App\Service;

interface MeteoGaliciaServiceInterface
{
    /** @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float}|null */
    public function getCurrentConditions(float $lat, float $lng): ?array;

    public function updateClimateScores(): int;
}
