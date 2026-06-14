<?php

declare(strict_types=1);

namespace App\Service\Validation;

use DateTimeInterface;

class ExifValidationResult
{
    public bool $isValid                     = false;
    public float $confidence                 = 0.0;
    public ?float $exifLatitude              = null;
    public ?float $exifLongitude             = null;
    public ?float $gpsDistanceKm             = null;
    public ?bool $gpsCoordinatesMatch        = null;
    public ?DateTimeInterface $exifTimestamp = null;
    public bool $timestampRecent             = false;

    /** @var array<string, mixed> */
    public array $deviceInfo = [];

    /** @var string[] */
    public array $deviceAnomalies = [];

    /** @var string[] */
    public array $warnings = [];

    public function addWarning(string $warning): void
    {
        $this->warnings[] = $warning;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'is_valid'              => $this->isValid,
            'confidence'            => $this->confidence,
            'exif_latitude'         => $this->exifLatitude,
            'exif_longitude'        => $this->exifLongitude,
            'gps_distance_km'       => $this->gpsDistanceKm,
            'gps_coordinates_match' => $this->gpsCoordinatesMatch,
            'exif_timestamp'        => $this->exifTimestamp?->format('c'),
            'timestamp_recent'      => $this->timestampRecent,
            'device_info'           => $this->deviceInfo,
            'device_anomalies'      => $this->deviceAnomalies,
            'warnings'              => $this->warnings,
        ];
    }
}
