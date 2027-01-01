<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anonymization;

use App\Service\Anonymization\AnonymizationService;
use App\Service\CircuitBreakerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @requires extension gd
 */
class AnonymizationServiceTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private CircuitBreakerInterface&MockObject $circuitBreaker;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->circuitBreaker = $this->createMock(CircuitBreakerInterface::class);
    }

    public function testProcessHandlesInvalidImageBytesGracefully(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service = new AnonymizationService(
            $this->httpClient,
            $this->circuitBreaker,
        );

        $result = $service->process('not-a-valid-image');
        self::assertFalse($result['safe'], 'Invalid image must never be published');

        $this->assertSame('not-a-valid-image', $result['anonymizedBytes']);
        $this->assertFalse($result['hasFaces']);
        $this->assertSame(0, $result['faceCount']);
    }

    public function testProcessHandlesEmptyImageBytesGracefully(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service = new AnonymizationService(
            $this->httpClient,
            $this->circuitBreaker,
        );

        $result = $service->process('');
        self::assertFalse($result['safe']);

        $this->assertSame('', $result['anonymizedBytes']);
    }

    public function testExifStrippingProducesValidOutput(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $service = new AnonymizationService(
            $this->httpClient,
            $this->circuitBreaker,
        );

        $imageBytes = $this->createTestImage();
        $result = $service->process($imageBytes);
        self::assertFalse($result['safe'], 'Fallback or partial anonymization is not a privacy attestation');

        $this->assertNotEmpty($result['anonymizedBytes']);
        $this->assertNotSame($imageBytes, $result['anonymizedBytes']);
    }

    public function testFaceDetectionFallsBackToLocalBlurWhenCircuitBreakerIsOpen(): void
    {
        $this->circuitBreaker->method('isAvailable')->willReturn(false);

        $this->httpClient->expects($this->never())
            ->method('request');

        $this->circuitBreaker->expects($this->never())
            ->method('recordSuccess');

        $service = new AnonymizationService(
            $this->httpClient,
            $this->circuitBreaker,
        );

        $imageBytes = $this->createTestImage();
        $result = $service->process($imageBytes);
        self::assertFalse($result['safe'], 'Fallback or partial anonymization is not a privacy attestation');

        $this->assertNotEmpty($result['anonymizedBytes']);
        $this->assertTrue($result['hasFaces']);
    }

    /**
     * Creates a minimal valid JPEG image for testing.
     */
    private function createTestImage(): string
    {
        $image = imagecreatetruecolor(128, 128);

        $red = imagecolorallocate($image, 255, 0, 0);
        $green = imagecolorallocate($image, 0, 255, 0);
        $blue = imagecolorallocate($image, 0, 0, 255);
        $white = imagecolorallocate($image, 255, 255, 255);

        self::assertNotFalse($red);
        self::assertNotFalse($green);
        self::assertNotFalse($blue);
        self::assertNotFalse($white);
        imagefilledrectangle($image, 0, 0, 43, 127, $red);
        imagefilledrectangle($image, 44, 0, 85, 127, $green);
        imagefilledrectangle($image, 86, 0, 127, 127, $blue);
        imagefilledellipse($image, 64, 64, 40, 40, $white);

        ob_start();
        imagejpeg($image, null, 90);
        $imageData = ob_get_clean();

        imagedestroy($image);

        return false !== $imageData ? $imageData : '';
    }
}
