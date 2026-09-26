<?php

declare(strict_types=1);

namespace App\Service\Validation;

interface ExifValidationServiceInterface
{
    /**
     * @param array<string, mixed> $exifData
     */
    public function validate(array $exifData, float $reportedLat, float $reportedLon): ExifValidationResult;
}
