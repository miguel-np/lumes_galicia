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

    public function testLocalStorageNeverInventsRemotePublicUrls(): void
    {
        $service = new S3StorageService($this->privateStorage, $this->publicStorage, allowPublicUrl: false);
        $this->expectException(\LogicException::class);
        $service->getPublicUrl('anonymized/2026/06/13/synthetic.webp');
    }

    public function testReadOriginalUsesOnlyPrivateStorageAndClosesStream(): void
    {
        $key = 'originals/2026/06/13/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        fwrite($stream, 'synthetic image content');
        rewind($stream);
        $this->privateStorage->expects(self::once())->method('readStream')->with($key)->willReturn($stream);
        $this->publicStorage->expects(self::never())->method('readStream');

        self::assertSame('synthetic image content', $this->service->readOriginal($key));
        self::assertFalse(is_resource($stream));
    }

    /** @dataProvider invalidOriginalKeys */
    public function testReadOriginalRejectsUntrustedKeys(string $key): void
    {
        $this->privateStorage->expects(self::never())->method('readStream');
        $this->publicStorage->expects(self::never())->method('readStream');
        $this->expectException(\InvalidArgumentException::class);
        $this->service->readOriginal($key);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidOriginalKeys(): iterable
    {
        yield 'loopback URL' => ['http://127.0.0.1/private'];
        yield 'IPv6 URL' => ['http://[::1]/private'];
        yield 'link local URL' => ['http://169.254.169.254/private'];
        yield 'file URL' => ['file:///private'];
        yield 'external URL' => ['https://example.invalid/redirect'];
        yield 'traversal' => ['originals/../../private.jpg'];
        yield 'public key' => ['anonymized/2026/01/01/0189c5d5-6f33-7c1d-8ace-120000000001.webp'];
    }

    public function testReadOriginalRejectsStreamOverLimit(): void
    {
        $key = 'originals/2026/06/13/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat('x', 9));
        rewind($stream);
        $this->privateStorage->expects(self::once())->method('readStream')->willReturn($stream);
        $this->expectException(\RuntimeException::class);
        $this->service->readOriginal($key, 8);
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
