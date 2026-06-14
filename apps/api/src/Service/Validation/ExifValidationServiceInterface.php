<?php

declare(strict_types=1);

namespace App\Service\Validation;

use App\Service\Validation\ExifValidationResult;

interface ExifValidationServiceInterface
{
    /**
     * @param array<string, mixed> $exifData
     */
    public function validate(array $exifData, float $reportedLat, float $reportedLon): ExifValidationResult;
}
