<?php

declare(strict_types=1);

namespace App\Service\Scoring;

use App\Service\Scoring\AggregatedScore;

interface ImageScoringServiceInterface
{
    public function score(string $imageUrl): AggregatedScore;
}
