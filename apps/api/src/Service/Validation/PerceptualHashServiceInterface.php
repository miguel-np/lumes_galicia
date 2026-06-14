<?php

declare(strict_types=1);

namespace App\Service\Validation;

interface PerceptualHashServiceInterface
{
    public function generateFromBytes(string $imageBytes): ?string;

    public function generateFromFile(string $filePath): ?string;

    public function hammingDistance(string $hash1, string $hash2): int;

    public function isDuplicate(string $hash1, string $hash2, int $threshold = 8): bool;
}
