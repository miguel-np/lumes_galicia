<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\Validation\ResolutionValidationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ResolutionValidationServiceTest extends TestCase
{
    private ResolutionValidationService $service;

    protected function setUp(): void
    {
        $this->service = new ResolutionValidationService();
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function createValidImageBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        if (false === $image) {
            $this->markTestSkipped('GD library not available');
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, (int) $white);

        ob_start();
        imagejpeg($image);
        $data = ob_get_clean();
        imagedestroy($image);

        return false !== $data ? $data : '';
    }

    public function testItValidatesGoodImage(): void
    {
        $bytes = $this->createValidImageBytes(1024, 768);
        $result = $this->service->validate($bytes);

        $this->assertTrue($result->isValid);
        $this->assertSame(1024, $result->width);
        $this->assertSame(768, $result->height);
        $this->assertGreaterThan(0, $result->fileSizeBytes);
        $this->assertEmpty($result->getErrors());
    }

    public function testItRejectsImageTooSmall(): void
    {
        $bytes = $this->createValidImageBytes(100, 100);
        $result = $this->service->validate($bytes);

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->getErrors());
    }

    public function testItRejectsImageTooLarge(): void
    {
        // Use a service with a very small max size for testing
        $service = new ResolutionValidationService(minWidth: 640, minHeight: 480, maxSizeBytes: 10);
        $bytes = $this->createValidImageBytes(800, 600);
        $result = $service->validate($bytes);

        $this->assertFalse($result->isValid);
        $this->assertTrue($result->sizeExceeded);
    }

    public function testItRejectsInvalidAspectRatio(): void
    {
        $bytes = $this->createValidImageBytes(100, 800);
        $result = $this->service->validate($bytes);

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->getErrors());
    }

    public function testItHandlesEmptyBytes(): void
    {
        $bytes = '';
        $result = $this->service->validate($bytes);

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->getErrors());
    }

    public function testItSetsWidthAndHeightOnValidImage(): void
    {
        $bytes = $this->createValidImageBytes(800, 400);
        $result = $this->service->validate($bytes);

        $this->assertSame(800, $result->width);
        $this->assertSame(400, $result->height);
        $this->assertEquals(2.0, $result->aspectRatio);
    }

    #[DataProvider('invalidImageDataProvider')]
    public function testItRejectsVariousInvalidInputs(string $input, string $expectedErrorContains): void
    {
        $result = $this->service->validate($input);

        $this->assertFalse($result->isValid);

        $errorMessages = implode(' ', $result->getErrors());
        $this->assertStringContainsString($expectedErrorContains, $errorMessages);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidImageDataProvider(): array
    {
        return [
            'empty string' => ['', 'unable to decode'],
            'random bytes' => ['not_a_valid_image_data_xyz', 'unable to decode'],
            'null bytes' => ["\x00\x00\x00\x00\x00\x00\x00\x00", 'unable to decode'],
        ];
    }

    public function testValidateFromPathWithNonExistentFile(): void
    {
        $result = $this->service->validateFromPath('/nonexistent/path/image.jpg');

        $this->assertFalse($result->isValid);
        $this->assertNotEmpty($result->getErrors());
    }

    public function testItAddsWarningForUnusualAspectRatio(): void
    {
        $bytes = $this->createValidImageBytes(2500, 600);
        $result = $this->service->validate($bytes);

        $this->assertNotEmpty($result->getWarnings());
    }

    public function testItDoesNotWarnForAspectRatioAtTheThreshold(): void
    {
        $result = $this->service->validate($this->createValidImageBytes(2400, 600));
        self::assertEmpty($result->getWarnings());
    }

    public function testOversizedPixelHeaderIsRejectedBeforeDecode(): void
    {
        // A synthetic image header, deliberately without pixel data.
        $ihdr = pack('NNCCCCC', 6000, 6000, 8, 2, 0, 0, 0);
        $chunk = 'IHDR'.$ihdr;
        $bytes = "\x89PNG\r\n\x1a\n".pack('N', strlen($ihdr)).$chunk.pack('N', crc32($chunk));
        $result = $this->service->validate($bytes);
        self::assertFalse($result->isValid);
        self::assertTrue($result->sizeExceeded);
        self::assertStringContainsString('pixel count', implode(' ', $result->getErrors()));
    }
}
