<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anonymization;

use App\Service\Anonymization\AnonymizationService;
use App\Service\CircuitBreakerInterface;
use App\Service\Storage\S3StorageServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @requires extension gd
 */
class AnonymizationServiceTest extends TestCase
{
    private S3StorageServiceInterface&MockObject $storageService;
    private HttpClientInterface&MockObject $httpClient;
    private CircuitBreakerInterface&MockObject $circuitBreaker;

    protected function setUp(): void
    {
        $this->storageService = $this->createMock(S3StorageServiceInterface::class);
        $this->httpClient     = $this->createMock(HttpClientInterface::class);
        $this->circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
    }

    public function test_process_handles_invalid_image_bytes_gracefully(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service = new AnonymizationService(
            $this->storageService,
            $this->httpClient,
            $this->circuitBreaker,
        );

        $result = $service->process('not-a-valid-image');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('anonymizedBytes', $result);
        $this->assertArrayHasKey('hasFaces', $result);
        $this->assertArrayHasKey('faceCount', $result);
        $this->assertArrayHasKey('safe', $result);
        $this->assertArrayHasKey('explicitContent', $result);
        $this->assertSame('not-a-valid-image', $result['anonymizedBytes']);
        $this->assertFalse($result['hasFaces']);
        $this->assertSame(0, $result['faceCount']);
    }

    public function test_process_handles_empty_image_bytes_gracefully(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service = new AnonymizationService(
            $this->storageService,
            $this->httpClient,
            $this->circuitBreaker,
        );

        $result = $service->process('');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('anonymizedBytes', $result);
        $this->assertArrayHasKey('hasFaces', $result);
        $this->assertArrayHasKey('faceCount', $result);
        $this->assertSame('', $result['anonymizedBytes']);
    }

    public function test_exif_stripping_produces_valid_output(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service    = new AnonymizationService(
            $this->storageService,
            $this->httpClient,
            $this->circuitBreaker,
        );

        $imageBytes = $this->createTestImage();
        $result     = $service->process($imageBytes);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result['anonymizedBytes']);
        $this->assertNotSame($imageBytes, $result['anonymizedBytes']);
    }

    public function test_face_detection_falls_back_to_local_blur_when_circuit_breaker_is_open(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $this->httpClient->expects($this->never())
            ->method('request');

        $this->circuitBreaker->expects($this->never())
            ->method('recordSuccess');

        $service    = new AnonymizationService(
            $this->storageService,
            $this->httpClient,
            $this->circuitBreaker,
        );

        $imageBytes = $this->createTestImage();
        $result     = $service->process($imageBytes);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result['anonymizedBytes']);
        $this->assertTrue($result['hasFaces']);
    }

    /**
     * Creates a minimal valid JPEG image for testing.
     */
    private function createTestImage(): string
    {
        $image = imagecreatetruecolor(128, 128);

        $red   = imagecolorallocate($image, 255, 0, 0);
        $green = imagecolorallocate($image, 0, 255, 0);
        $blue  = imagecolorallocate($image, 0, 0, 255);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefilledrectangle($image, 0, 0, 43, 127, $red);
        imagefilledrectangle($image, 44, 0, 85, 127, $green);
        imagefilledrectangle($image, 86, 0, 127, 127, $blue);
        imagefilledellipse($image, 64, 64, 40, 40, $white);

        ob_start();
        imagejpeg($image, null, 90);
        $imageData = ob_get_clean();

        imagedestroy($image);

        return $imageData !== false ? $imageData : '';
    }
}
