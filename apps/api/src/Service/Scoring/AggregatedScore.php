<?php

declare(strict_types=1);

namespace App\Service\Scoring;

final class AggregatedScore
{
    /**
     * @param list<array<string, mixed>|string>|null $googleVisionLabels
     * @param list<array<string, mixed>|string>|null $awsRekognitionLabels
     * @param list<string>|null                      $hiveModerationFlags
     * @param list<array<string, mixed>|string>|null $localModelLabels
     * @param list<string>                           $flags
     */
    public function __construct(
        public ?float $googleVisionScore = null,
        public ?array $googleVisionLabels = null,
        public ?float $awsRekognitionScore = null,
        public ?array $awsRekognitionLabels = null,
        public ?float $hiveModerationScore = null,
        public ?array $hiveModerationFlags = null,
        public ?float $hiveModerationNsfwScore = null,
        public bool $usedLocalFallback = false,
        public ?float $localModelScore = null,
        public ?array $localModelLabels = null,
        public ?string $decision = null,
        public array $flags = [],
        public ?float $combinedScore = null,
    ) {
    }

    public function hasSmokeOrFire(): bool
    {
        $smokeFireLabels = ['fire', 'smoke', 'flame', 'burning', 'wildfire', 'forest fire', 'incendio', 'fume', 'lume'];

        $allLabels = array_merge(
            $this->googleVisionLabels ?? [],
            $this->awsRekognitionLabels ?? [],
            $this->localModelLabels ?? [],
        );

        foreach ($allLabels as $label) {
            $labelName = \is_string($label) ? strtolower($label) : strtolower($label['name'] ?? $label['description'] ?? '');

            foreach ($smokeFireLabels as $target) {
                if (str_contains($labelName, $target)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function isExplicitContent(): bool
    {
        if (null !== $this->hiveModerationNsfwScore && $this->hiveModerationNsfwScore > 0.8) {
            return true;
        }

        $explicitFlags = ['explicit_nudity', 'sexual_activity', 'graphic_violence'];

        foreach ($this->flags as $flag) {
            if (\in_array($flag, $explicitFlags, true)) {
                return true;
            }
        }

        return false;
    }

    public function getDecisionConfidence(): float
    {
        $scores = array_filter([
            $this->googleVisionScore,
            $this->awsRekognitionScore,
            $this->hiveModerationScore,
            $this->localModelScore,
        ], static fn ($s) => null !== $s);

        if (0 === \count($scores)) {
            return 0.0;
        }

        return round(array_sum($scores) / \count($scores), 4);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'google_vision_score' => $this->googleVisionScore,
            'google_vision_labels' => $this->googleVisionLabels,
            'aws_rekognition_score' => $this->awsRekognitionScore,
            'aws_rekognition_labels' => $this->awsRekognitionLabels,
            'hive_moderation_score' => $this->hiveModerationScore,
            'hive_moderation_flags' => $this->hiveModerationFlags,
            'hive_moderation_nsfw_score' => $this->hiveModerationNsfwScore,
            'used_local_fallback' => $this->usedLocalFallback,
            'local_model_score' => $this->localModelScore,
            'local_model_labels' => $this->localModelLabels,
            'decision' => $this->decision,
            'flags' => $this->flags,
            'combined_score' => $this->combinedScore,
        ];
    }
}
