<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Validation;

use App\Service\Validation\PerceptualHashService;
use PHPUnit\Framework\TestCase;

class PerceptualHashServiceTest extends TestCase
{
    private PerceptualHashService $service;

    protected function setUp(): void
    {
        $this->service = new PerceptualHashService();
    }

    public function testGenerateFromBytesProducesHexString(): void
    {
        $imageBytes = $this->createTestImage();

        $hash = $this->service->generateFromBytes($imageBytes);

        $this->assertNotNull($hash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/i', $hash);
    }

    public function testGenerateFromBytesReturnsNullForInvalidData(): void
    {
        $hash = $this->service->generateFromBytes('not an image');

        $this->assertNull($hash);
    }

    public function testSameImageProducesSameHash(): void
    {
        $imageBytes = $this->createTestImage();

        $hash1 = $this->service->generateFromBytes($imageBytes);
        $hash2 = $this->service->generateFromBytes($imageBytes);

        $this->assertNotNull($hash1);
        $this->assertNotNull($hash2);
        $this->assertSame($hash1, $hash2);
    }

    public function testHammingDistanceIdentical(): void
    {
        $imageBytes = $this->createTestImage();

        $hash = $this->service->generateFromBytes($imageBytes);
        $this->assertNotNull($hash);

        $distance = $this->service->hammingDistance($hash, $hash);
        $this->assertSame(0, $distance);
    }

    public function testIsDuplicateWithIdenticalHash(): void
    {
        $imageBytes = $this->createTestImage();

        $hash = $this->service->generateFromBytes($imageBytes);
        $this->assertNotNull($hash);

        $this->assertTrue($this->service->isDuplicate($hash, $hash));
    }

    public function testIsDuplicateWithDifferentHash(): void
    {
        $this->assertTrue(
            $this->service->isDuplicate(
                '0000000000000000000000000000000000000000000000000000000000000000',
                'ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff',
                256,
            ),
        );

        $this->assertFalse(
            $this->service->isDuplicate(
                '0000000000000000000000000000000000000000000000000000000000000000',
                'ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff',
                5,
            ),
        );
    }

    public function testHammingDistanceWithMalformedHash(): void
    {
        $distance = $this->service->hammingDistance('zzz', 'aaa');
        $this->assertSame(\PHP_INT_MAX, $distance);
    }

    public function testHammingDistanceRejectsTruncatedHashes(): void
    {
        self::assertSame(\PHP_INT_MAX, $this->service->hammingDistance(str_repeat('0', 64), '00'));
    }

    public function testGenerateFromNonexistentFile(): void
    {
        $hash = $this->service->generateFromFile('/tmp/nonexistent_image_'.uniqid().'.jpg');
        $this->assertNull($hash);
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

        return $imageData;
    }
}
