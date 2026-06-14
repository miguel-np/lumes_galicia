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

    public function getPublicUrl(string $key): string
    {
        return sprintf('https://%s.s3.amazonaws.com/%s', $_ENV['S3_BUCKET'] ?? 'lume-galicia-media', $key);
    }

    public function getTemporaryUrl(string $key, int $expiresIn = 3600): string
    {
        return $this->getPublicUrl($key);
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
