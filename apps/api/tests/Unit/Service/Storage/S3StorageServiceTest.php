<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Storage;

use App\Service\Storage\S3StorageService;
use PHPUnit\Framework\TestCase;

class S3StorageServiceTest extends TestCase
{
    private object $privateStorage;
    private object $publicStorage;
    private S3StorageService $service;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\League\Flysystem\Filesystem::class)) {
            eval('namespace League\Flysystem { class Filesystem {
                public function write(string $path, string $contents, array $config = []): void {}
                public function has(string $path): bool { return false; }
                public function delete(string $path): void {}
                public function read(string $path): string { return ""; }
                public function readStream(string $path) {}
                public function writeStream(string $path, $contents, array $config = []): void {}
                public function deleteDirectory(string $path): void {}
                public function createDirectory(string $path, array $config = []): void {}
                public function listContents(string $path, bool $deep = false): array { return []; }
                public function move(string $source, string $destination, array $config = []): void {}
                public function copy(string $source, string $destination, array $config = []): void {}
                public function fileExists(string $path): bool { return false; }
                public function directoryExists(string $path): bool { return false; }
                public function getVisibility(string $path): string { return ""; }
                public function setVisibility(string $path, string $visibility): void {}
                public function mimeType(string $path): string { return ""; }
                public function lastModified(string $path): int { return 0; }
                public function fileSize(string $path): int { return 0; }
                public function checksum(string $path, array $config = []): string { return ""; }
                public function publicUrl(string $path, array $config = []): string { return ""; }
                public function temporaryUrl(string $path, \DateTimeInterface $expiresAt, array $config = []): string { return ""; }
                public function generateTemporaryUrl(string $path, \DateTimeInterface $expiresAt, array $config = []): string { return ""; }
            } }');
        }
    }

    protected function setUp(): void
    {
        $this->privateStorage = $this->createMock(\League\Flysystem\Filesystem::class);
        $this->publicStorage = $this->createMock(\League\Flysystem\Filesystem::class);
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

        $this->assertTrue(true);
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
