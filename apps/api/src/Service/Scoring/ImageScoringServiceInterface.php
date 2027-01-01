<?php

declare(strict_types=1);

namespace App\Service\Scoring;

interface ImageScoringServiceInterface
{
    public function scoreBytes(string $imageBytes): AggregatedScore;
}
