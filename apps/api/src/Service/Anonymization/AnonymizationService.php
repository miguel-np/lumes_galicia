<?php

declare(strict_types=1);

namespace App\Service\Anonymization;

/**
 * Quarantines images until a verified local anonymizer and publication
 * policy exist. Pixelation and face-only heuristics cannot attest removal
 * of identifying faces, plates and text. Never send private media outside
 * the platform as a side effect of report submission.
 */
final readonly class AnonymizationService implements AnonymizationServiceInterface
{
    public function process(string $imageBytes): array
    {
        // The authorized original is retained in private storage by the
        // caller. There is no verified public derivative; do not generate or
        // return an original disguised as one, or assert unknown face/content
        // detection results.
        return [
            'anonymizedBytes' => '',
            'hasFaces' => null,
            'faceCount' => null,
            'safe' => false,
            'explicitContent' => null,
        ];
    }
}
