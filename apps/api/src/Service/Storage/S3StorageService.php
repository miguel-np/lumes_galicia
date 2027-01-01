<?php

declare(strict_types=1);

namespace App\Service\Storage;

use League\Flysystem\Filesystem;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class S3StorageService implements S3StorageServiceInterface
{
    public function __construct(
        private Filesystem $privateStorage,
        private Filesystem $publicStorage,
        private ?LoggerInterface $logger = null,
        private bool $allowPublicUrl = true,
    ) {
    }

    public function storeOriginal(string $imageBytes, string $contentType = 'image/jpeg'): string
    {
        $key = sprintf('originals/%s/%s.jpg', date('Y/m/d'), Uuid::v7()->toRfc4122());

        $this->privateStorage->write($key, $imageBytes, [
            'ContentType' => $contentType,
            'ACL' => 'private',
        ]);

        $this->logger?->info('S3StorageService: original image stored at {key}', ['key' => $key]);

        return $key;
    }

    public function storeAnonymized(string $imageBytes, string $contentType = 'image/webp'): string
    {
        $key = sprintf('anonymized/%s/%s.webp', date('Y/m/d'), Uuid::v7()->toRfc4122());

        $this->publicStorage->write($key, $imageBytes, [
            'ContentType' => $contentType,
            'ACL' => 'public-read',
            'CacheControl' => 'max-age=2592000, public',
        ]);

        $this->logger?->info('S3StorageService: anonymized image stored at {key}', ['key' => $key]);

        return $key;
    }

    public function readOriginal(string $key, int $maxBytes = 10_485_760): string
    {
        if (1 !== preg_match('#\Aoriginals/\d{4}/\d{2}/\d{2}/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg\z#', $key)) {
            throw new \InvalidArgumentException('Invalid original image key.');
        }
        if ($maxBytes <= 0 || $maxBytes > 10_485_760) {
            throw new \InvalidArgumentException('Invalid original image size limit.');
        }

        $stream = $this->privateStorage->readStream($key);

        try {
            $bytes = stream_get_contents($stream, $maxBytes + 1);
            if (false === $bytes || '' === $bytes || \strlen($bytes) > $maxBytes) {
                throw new \RuntimeException('Original image could not be read within the permitted size.');
            }

            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    public function getPublicUrl(string $key): string
    {
        if (!$this->allowPublicUrl) {
            throw new \LogicException('Local storage does not publish remote URLs.');
        }

        return sprintf('https://%s.s3.amazonaws.com/%s', $_ENV['S3_BUCKET'] ?? 'lume-galicia-media', $key);
    }

    public function deleteOriginal(string $key): void
    {
        if ($this->privateStorage->has($key)) {
            $this->privateStorage->delete($key);
            $this->logger?->info('S3StorageService: original image deleted at {key}', ['key' => $key]);
        }
    }

    public function deleteAnonymized(string $key): void
    {
        if ($this->publicStorage->has($key)) {
            $this->publicStorage->delete($key);
            $this->logger?->info('S3StorageService: anonymized image deleted at {key}', ['key' => $key]);
        }
    }
}
