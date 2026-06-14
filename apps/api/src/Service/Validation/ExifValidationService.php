<?php

declare(strict_types=1);

namespace App\Service\Validation;

use DateTimeImmutable;
use Psr\Log\LoggerInterface;

use function count;
use function in_array;
use function is_string;
use function sprintf;

final class ExifValidationService implements ExifValidationServiceInterface
{
    private const float GPS_TOLERANCE_KM  = 1.0;
    private const int MAX_IMAGE_AGE_HOURS = 168;
    private const float DEGREES_TO_KM     = 111.32;

    public function __construct(
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param array<string, mixed> $exifData
     */
    public function validate(array $exifData, float $reportedLatitude, float $reportedLongitude): ExifValidationResult
    {
        $result = new ExifValidationResult();

        $hasGps = $this->hasGpsData($exifData);

        if ($hasGps) {
            $gpsLatitude  = $this->parseGpsCoordinate($exifData['GPSLatitude'] ?? [], $exifData['GPSLatitudeRef'] ?? 'N');
            $gpsLongitude = $this->parseGpsCoordinate($exifData['GPSLongitude'] ?? [], $exifData['GPSLongitudeRef'] ?? 'E');

            if ($gpsLatitude !== null && $gpsLongitude !== null) {
                $result->exifLatitude  = $gpsLatitude;
                $result->exifLongitude = $gpsLongitude;

                $distanceKm                  = $this->calculateDistance($reportedLatitude, $reportedLongitude, $gpsLatitude, $gpsLongitude);
                $result->gpsDistanceKm       = $distanceKm;
                $result->gpsCoordinatesMatch = $distanceKm <= self::GPS_TOLERANCE_KM;

                if ($distanceKm > self::GPS_TOLERANCE_KM) {
                    $result->addWarning(sprintf(
                        'ExifValidationService: GPS distance %.4f km exceeds tolerance %.4f km',
                        $distanceKm,
                        self::GPS_TOLERANCE_KM
                    ));
                }
            } else {
                $result->addWarning('ExifValidationService: unable to parse GPS coordinates');
            }
        } else {
            $result->addWarning('ExifValidationService: no GPS data found in EXIF');
            $result->gpsCoordinatesMatch = null;
        }

        $timestamp = $this->parseExifTimestamp($exifData);

        if ($timestamp !== null) {
            $result->exifTimestamp   = $timestamp;
            $hoursElapsed            = (time() - $timestamp->getTimestamp()) / 3600;
            $result->timestampRecent = $hoursElapsed <= self::MAX_IMAGE_AGE_HOURS;

            if (!$result->timestampRecent) {
                $result->addWarning(sprintf(
                    'ExifValidationService: image is %.1f hours old (max %d hours)',
                    $hoursElapsed,
                    self::MAX_IMAGE_AGE_HOURS
                ));
            }
        } else {
            $result->timestampRecent = false;
            $result->addWarning('ExifValidationService: no timestamp found in EXIF');
        }

        $deviceInfo              = $this->extractDeviceInfo($exifData);
        $result->deviceInfo      = $deviceInfo;
        $result->deviceAnomalies = $this->checkDeviceAnomalies($deviceInfo);

        foreach ($result->deviceAnomalies as $anomaly) {
            $result->addWarning('ExifValidationService: device anomaly detected: ' . $anomaly);
        }

        $checks = array_filter([
            $result->gpsCoordinatesMatch ?? true,
            $result->timestampRecent,
            empty($result->deviceAnomalies),
        ]);

        $result->isValid    = count($checks) === 3;
        $result->confidence = count($checks) / 3;

        $this->logger?->debug('ExifValidationService: validation complete', [
            'is_valid'   => $result->isValid,
            'confidence' => $result->confidence,
            'warnings'   => $result->warnings,
        ]);

        return $result;
    }

    /**
     * @param array<string, mixed> $exifData
     */
    private function hasGpsData(array $exifData): bool
    {
        return !empty($exifData['GPSLatitude'])
            && !empty($exifData['GPSLongitude']);
    }

    /**
     * @param list<string|int|float> $coordinateParts
     */
    private function parseGpsCoordinate(array $coordinateParts, string $ref): ?float
    {
        if (count($coordinateParts) < 3) {
            return null;
        }

        $degrees = $this->parseExifRational($coordinateParts[0]);
        $minutes = $this->parseExifRational($coordinateParts[1]);
        $seconds = $this->parseExifRational($coordinateParts[2]);

        if ($degrees === null || $minutes === null || $seconds === null) {
            return null;
        }

        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);

        if (in_array(strtoupper($ref), ['S', 'W'], true)) {
            $decimal = -$decimal;
        }

        return round($decimal, 8);
    }

    private function parseExifRational(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float)$value;
        }

        if (is_string($value) && str_contains($value, '/')) {
            $parts = explode('/', $value);

            if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1]) && (float)$parts[1] !== 0.0) {
                return (float)$parts[0] / (float)$parts[1];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $exifData
     */
    private function parseExifTimestamp(array $exifData): ?DateTimeImmutable
    {
        if (!empty($exifData['DateTimeOriginal'])) {
            $dateTime = DateTimeImmutable::createFromFormat('Y:m:d H:i:s', (string)$exifData['DateTimeOriginal']);

            if ($dateTime !== false) {
                return $dateTime;
            }
        }

        if (!empty($exifData['DateTime'])) {
            $dateTime = DateTimeImmutable::createFromFormat('Y:m:d H:i:s', (string)$exifData['DateTime']);

            if ($dateTime !== false) {
                return $dateTime;
            }
        }

        if (!empty($exifData['DateTimeDigitized'])) {
            $dateTime = DateTimeImmutable::createFromFormat('Y:m:d H:i:s', (string)$exifData['DateTimeDigitized']);

            if ($dateTime !== false) {
                return $dateTime;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $exifData
     *
     * @return array<string, mixed>
     */
    private function extractDeviceInfo(array $exifData): array
    {
        return [
            'make'         => $exifData['Make'] ?? null,
            'model'        => $exifData['Model'] ?? null,
            'software'     => $exifData['Software'] ?? null,
            'image_width'  => $exifData['ExifImageWidth'] ?? $exifData['ImageWidth'] ?? null,
            'image_height' => $exifData['ExifImageHeight'] ?? $exifData['ImageHeight'] ?? null,
            'orientation'  => $exifData['Orientation'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $deviceInfo
     *
     * @return string[]
     */
    private function checkDeviceAnomalies(array $deviceInfo): array
    {
        $anomalies = [];

        $suspiciousMake = ['unknown', 'none', 'generic', 'test'];
        $make           = strtolower((string)($deviceInfo['make'] ?? ''));

        if ($make !== '' && in_array($make, $suspiciousMake, true)) {
            $anomalies[] = 'suspicious device make: ' . $make;
        }

        $width  = $deviceInfo['image_width'] ?? null;
        $height = $deviceInfo['image_height'] ?? null;

        if ($width !== null && $height !== null) {
            if ((int)$width < 100 || (int)$height < 100) {
                $anomalies[] = 'unusually small image dimensions';
            }
        }

        $orientation = $deviceInfo['orientation'] ?? null;

        if ($orientation !== null && (int)$orientation === 1) {
            // Orientation 1 is normal; no anomaly
        }

        return $anomalies;
    }

    private function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return 6371.0 * $c;
    }
}
