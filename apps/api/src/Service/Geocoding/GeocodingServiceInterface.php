<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

interface GeocodingServiceInterface
{
    /** @return array{municipality: string, province: string, source_version: ?string} */
    public function resolve(float $lat, float $lng): array;
}
