<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Storage;

use App\Service\Storage\S3StorageService;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class S3StorageServiceTest extends TestCase
{
    private Filesystem&MockObject $privateStorage;
    private Filesystem&MockObject $publicStorage;
    private S3StorageService $service;

    protected function setUp(): void
    {
        $this->privateStorage = $this->createMock(Filesystem::class);
        $this->publicStorage = $this->createMock(Filesystem::class);
        $this->service = new S3StorageService(
            $this->privateStorage,
            $this->publicStorage,
        );
    }

    public function testStoreOriginalReturnsValidS3KeyPath(): void
    {
        $imageBytes = 'fake-image-bytes-content';
        $contentType = 'image/png';

        $writtenKey = null;
        $writtenBytes = null;
        $writtenConfig = null;

        $this->privateStorage
            ->method('write')
            ->willReturnCallback(static function (string $key, string $bytes, array $config) use (&$writtenKey, &$writtenBytes, &$writtenConfig): void {
                $writtenKey = $key;
                $writtenBytes = $bytes;
                $writtenConfig = $config;
            });

        $key = $this->service->storeOriginal($imageBytes, $contentType);

        $this->assertMatchesRegularExpression('#^originals/\d{4}/\d{2}/\d{2}/[a-f0-9-]{36}\.jpg$#', $key);
        $this->assertNotNull($writtenKey);
        $this->assertMatchesRegularExpression('#^originals/\d{4}/\d{2}/\d{2}/[a-f0-9-]{36}\.jpg$#', $writtenKey);
        $this->assertSame($imageBytes, $writtenBytes);
        $this->assertSame($contentType, $writtenConfig['ContentType'] ?? null);
        $this->assertSame('private', $writtenConfig['ACL'] ?? null);
    }

    public function testStoreAnonymizedReturnsValidS3KeyPath(): void
    {
        $imageBytes = 'fake-webp-bytes-content';
        $contentType = 'image/webp';

        $writtenKey = null;
        $writtenBytes = null;
        $writtenConfig = null;

        $this->publicStorage
            ->method('write')
            ->willReturnCallback(static function (string $key, string $bytes, array $config) use (&$writtenKey, &$writtenBytes, &$writtenConfig): void {
                $writtenKey = $key;
                $writtenBytes = $bytes;
                $writtenConfig = $config;
            });

        $key = $this->service->storeAnonymized($imageBytes, $contentType);

        $this->assertMatchesRegularExpression('#^anonymized/\d{4}/\d{2}/\d{2}/[a-f0-9-]{36}\.webp$#', $key);
        $this->assertNotNull($writtenKey);
        $this->assertMatchesRegularExpression('#^anonymized/\d{4}/\d{2}/\d{2}/[a-f0-9-]{36}\.webp$#', $writtenKey);
        $this->assertSame($imageBytes, $writtenBytes);
        $this->assertSame($contentType, $writtenConfig['ContentType'] ?? null);
        $this->assertSame('public-read', $writtenConfig['ACL'] ?? null);
        $this->assertSame('max-age=2592000, public', $writtenConfig['CacheControl'] ?? null);
    }

    public function testGetPublicUrlReturnsCorrectS3UrlFormat(): void
    {
        $key = 'anonymized/2026/06/13/abc-123.webp';

        $_ENV['S3_BUCKET'] = 'my-custom-bucket';
        $url = $this->service->getPublicUrl($key);
        $this->assertSame('https://my-custom-bucket.s3.amazonaws.com/anonymized/2026/06/13/abc-123.webp', $url);

        unset($_ENV['S3_BUCKET']);
        $url = $this->service->getPublicUrl($key);
        $this->assertSame('https://lume-galicia-media.s3.amazonaws.com/anonymized/2026/06/13/abc-123.webp', $url);
    }

    public function testDeleteOriginalDoesNotThrowWhenKeyDoesNotExist(): void
    {
        $this->privateStorage->method('has')->willReturn(false);

        $this->privateStorage->expects($this->never())->method('delete');

        $this->service->deleteOriginal('originals/nonexistent.jpg');
    }

    public function testDeleteOriginalDeletesWhenKeyExists(): void
    {
        $key = 'originals/2026/06/01/photo.jpg';

        $this->privateStorage->method('has')
            ->with($key)
            ->willReturn(true);

        $this->privateStorage->expects($this->once())
            ->method('delete')
            ->with($key);

        $this->service->deleteOriginal($key);
    }
}
