<?php

declare(strict_types=1);

namespace App\Service\Storage;

interface S3StorageServiceInterface
{
    public function storeOriginal(string $imageBytes, string $contentType = 'image/jpeg'): string;

    public function storeAnonymized(string $imageBytes, string $contentType = 'image/webp'): string;

    public function readOriginal(string $key, int $maxBytes = 10_485_760): string;

    public function getPublicUrl(string $key): string;

    public function deleteOriginal(string $key): void;

    public function deleteAnonymized(string $key): void;
}
