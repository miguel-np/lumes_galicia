<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Service\Validation\ExifValidationService;
use App\Service\Validation\PerceptualHashService;
use App\Service\Validation\ResolutionValidationService;
use PHPUnit\Framework\TestCase;

class CitizenReportFlowTest extends TestCase
{
    private ExifValidationService $exifValidationService;
    private PerceptualHashService $perceptualHashService;
    private ResolutionValidationService $resolutionValidationService;

    protected function setUp(): void
    {
        $this->exifValidationService = new ExifValidationService();
        $this->perceptualHashService = new PerceptualHashService();
        $this->resolutionValidationService = new ResolutionValidationService(
            minWidth: 100,
            minHeight: 100,
            maxSizeBytes: 10485760,
        );
    }

    public function testFullValidationFlowWithValidImage(): void
    {
        $imageBytes = $this->createValidTestImage();

        $resolutionResult = $this->resolutionValidationService->validate($imageBytes);
        $this->assertTrue($resolutionResult->isValid, 'Image should pass resolution validation');
        $this->assertEquals(200, $resolutionResult->width);
        $this->assertEquals(200, $resolutionResult->height);

        $perceptualHash = $this->perceptualHashService->generateFromBytes($imageBytes);
        $this->assertNotNull($perceptualHash, 'Image should produce a perceptual hash');
        $this->assertMatchesRegularExpression('/^[0-9a-f]+$/i', $perceptualHash);

        $exifData = [
            'GPSLatitude' => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef' => 'N',
            'GPSLongitude' => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef' => 'W',
            'DateTimeOriginal' => (new \DateTimeImmutable())->format('Y:m:d H:i:s'),
            'Make' => 'Apple',
            'Model' => 'iPhone 15 Pro',
        ];

        $exifResult = $this->exifValidationService->validate(
            $exifData,
            42.8778,
            -8.5472,
        );

        $this->assertTrue($exifResult->isValid, 'EXIF validation should pass');
        $this->assertTrue($exifResult->gpsCoordinatesMatch);
        $this->assertTrue($exifResult->timestampRecent);
    }

    public function testReportEntityLifecycle(): void
    {
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'test_phone'));
        $report->setReportedLatitude(42.8778);
        $report->setReportedLongitude(-8.5472);
        $report->setSeverityLevel(SeverityLevel::HIGH);
        $report->setReportDescription('Vexo lume preto do monte');

        self::assertNotSame((new CitizenReport())->getId()->toRfc4122(), $report->getId()->toRfc4122());
        $this->assertEquals(ValidationStatus::PENDING, $report->getValidationStatus());
        self::assertGreaterThanOrEqual($report->getCreatedAt(), $report->getUpdatedAt());

        $report->setTechnicalScore(0.95);
        $report->setAiScore(0.88);
        $report->setIdentityScore(0.75);
        $report->setReputationScore(0.90);

        $combined = $report->getCombinedScore();
        $this->assertEquals(0.87, $combined);

        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $this->assertEquals(ValidationStatus::VALIDATED, $report->getValidationStatus());

        $originalHash = $report->getId()->toRfc4122();
        $this->assertNotEmpty($originalHash);
    }

    public function testResolutionValidationRejectsSmallImage(): void
    {
        $smallImage = $this->createTestImageWithDimensions(50, 50);

        $result = $this->resolutionValidationService->validate($smallImage);

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->getErrors());
    }

    public function testResolutionValidationRejectsOversizedFile(): void
    {
        $strictValidator = new ResolutionValidationService(
            minWidth: 100,
            minHeight: 100,
            maxSizeBytes: 100,
        );

        $largeImage = $this->createValidTestImage();
        $result = $strictValidator->validate($largeImage);

        $this->assertTrue($result->sizeExceeded);
    }

    public function testExifValidationWithAlternateDateFormat(): void
    {
        $exifData = [
            'GPSLatitude' => ['42/1', '52/1', '40/1'],
            'GPSLatitudeRef' => 'N',
            'GPSLongitude' => ['8/1', '32/1', '50/1'],
            'GPSLongitudeRef' => 'W',
            'DateTimeDigitized' => (new \DateTimeImmutable())->format('Y:m:d H:i:s'),
        ];

        $result = $this->exifValidationService->validate(
            $exifData,
            42.8778,
            -8.5472,
        );

        $this->assertTrue($result->isValid);
        $this->assertNotNull($result->exifTimestamp);
        $this->assertTrue($result->timestampRecent);
    }

    public function testDuplicateDetectionWithPerceptualHash(): void
    {
        $imageBytes = $this->createValidTestImage();

        $hash1 = $this->perceptualHashService->generateFromBytes($imageBytes);
        $hash2 = $this->perceptualHashService->generateFromBytes($imageBytes);

        $this->assertNotNull($hash1);
        $this->assertNotNull($hash2);
        $this->assertSame($hash1, $hash2);
        $this->assertTrue($this->perceptualHashService->isDuplicate($hash1, $hash2));
    }

    public function testReportScoresPropagation(): void
    {
        $report = new CitizenReport();

        $this->assertNull($report->getTechnicalScore());
        $this->assertNull($report->getAiScore());
        $this->assertNull($report->getIdentityScore());
        $this->assertNull($report->getReputationScore());
        $this->assertEquals(0.0, $report->getCombinedScore());

        $report->setTechnicalScore(0.5);
        $report->setAiScore(0.5);

        $this->assertEquals(0.5, $report->getCombinedScore());
    }

    private function createValidTestImage(): string
    {
        return $this->createTestImageWithDimensions(200, 200);
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function createTestImageWithDimensions(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $blue = imagecolorallocate($image, 100, 150, 200);
        self::assertNotFalse($blue);
        imagefill($image, 0, 0, $blue);

        ob_start();
        imagejpeg($image, null, 90);
        $imageData = ob_get_clean();

        imagedestroy($image);

        return $imageData;
    }
}
