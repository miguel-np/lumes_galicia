<?php

declare(strict_types=1);

namespace App\Service\Scoring;

interface ImageScoringServiceInterface
{
    public function score(string $imageUrl): AggregatedScore;
}


