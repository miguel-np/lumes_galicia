<?php

declare(strict_types=1);

namespace App\Service\Anonymization;

interface AnonymizationServiceInterface
{
    /**
     * @return array{anonymizedBytes: string, hasFaces: ?bool, faceCount: ?int, safe: bool, explicitContent: ?bool}
     */
    public function process(string $imageBytes): array;
}
