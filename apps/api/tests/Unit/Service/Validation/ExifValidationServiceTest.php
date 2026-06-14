<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Validation;

use App\Service\Validation\ExifValidationService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class ExifValidationServiceTest extends TestCase
{
    private ExifValidationService $service;

    protected function setUp(): void
    {
        $this->service = new ExifValidationService();
    }

    public function test_validate_with_matching_gps_coordinates(): void
    {
        $exifData = [
            'GPSLatitude'      => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => (new DateTimeImmutable())->format('Y:m:d H:i:s'),
            'Make'             => 'Apple',
            'Model'            => 'iPhone 15',
        ];

        $result = $this->service->validate(
            $exifData,
            42.8778,
            -8.5472
        );

        $this->assertTrue($result->isValid);
        $this->assertEquals(42.8778, round((float)$result->exifLatitude, 4));
        $this->assertEquals(-8.5472, round((float)$result->exifLongitude, 4));
        $this->assertTrue($result->gpsCoordinatesMatch);
        $this->assertNotNull($result->exifTimestamp);
        $this->assertTrue($result->timestampRecent);
    }

    public function test_validate_with_divergent_gps_coordinates(): void
    {
        $exifData = [
            'GPSLatitude'      => ['43/1', '22/1', '0/1'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['8/1', '23/1', '0/1'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => '2026:06:07 10:00:00',
        ];

        $result = $this->service->validate(
            $exifData,
            42.0,
            -7.0
        );

        $this->assertFalse($result->isValid);
        $this->assertGreaterThan(1.0, $result->gpsDistanceKm);
        $this->assertFalse($result->gpsCoordinatesMatch);
        $this->assertNotEmpty($result->warnings);
    }

    public function test_validate_without_gps_data(): void
    {
        $exifData = [
            'Make'             => 'Samsung',
            'Model'            => 'Galaxy S24',
            'DateTimeOriginal' => '2026:06:07 15:00:00',
        ];

        $result = $this->service->validate(
            $exifData,
            42.8778,
            -8.5472
        );

        $this->assertFalse($result->isValid);
        $this->assertNull($result->gpsCoordinatesMatch);
        $this->assertNull($result->exifLatitude);
        $this->assertNull($result->exifLongitude);
    }

    public function test_validate_with_old_timestamp(): void
    {
        $exifData = [
            'GPSLatitude'      => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => '2025:12:01 10:00:00',
        ];

        $result = $this->service->validate(
            $exifData,
            42.8778,
            -8.5472
        );

        $this->assertFalse($result->isValid);
        $this->assertFalse($result->timestampRecent);
    }

    public function test_validate_with_suspicious_device_make(): void
    {
        $exifData = [
            'GPSLatitude'      => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => '2026:06:07 10:00:00',
            'Make'             => 'unknown',
        ];

        $result = $this->service->validate(
            $exifData,
            42.8778,
            -8.5472
        );

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->deviceAnomalies);
    }

    public function test_validate_with_rational_gps_values(): void
    {
        $exifData = [
            'GPSLatitude'      => ['420000/10000', '104/2', '80/2'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['80000/10000', '64/2', '100/2'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => (new DateTimeImmutable())->format('Y:m:d H:i:s'),
        ];

        $result = $this->service->validate(
            $exifData,
            42.8778,
            -8.5472
        );

        $this->assertTrue($result->isValid);
        $this->assertTrue($result->gpsCoordinatesMatch);
    }

    public function test_validate_empty_exif_returns_not_recent_and_no_gps(): void
    {
        $result = $this->service->validate(
            [],
            42.8778,
            -8.5472
        );

        $this->assertFalse($result->isValid);
        $this->assertFalse($result->timestampRecent);
        $this->assertNull($result->gpsCoordinatesMatch);
    }

    public function test_to_array_output(): void
    {
        $exifData = [
            'GPSLatitude'      => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef'   => 'N',
            'GPSLongitude'     => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef'  => 'W',
            'DateTimeOriginal' => '2026:06:07 12:00:00',
        ];

        $result = $this->service->validate($exifData, 42.8778, -8.5472);
        $array  = $result->toArray();

        $this->assertIsArray($array);
        $this->assertArrayHasKey('is_valid', $array);
        $this->assertArrayHasKey('confidence', $array);
        $this->assertArrayHasKey('exif_latitude', $array);
        $this->assertArrayHasKey('exif_longitude', $array);
        $this->assertArrayHasKey('gps_distance_km', $array);
    }
}
