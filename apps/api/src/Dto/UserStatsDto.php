<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Entity\UserReputation;

final readonly class UserStatsDto
{
    public function __construct(
        public int $totalReports,
        public int $validatedReports,
        public int $rejectedReports,
        public float $reputationScore,
    ) {
    }

    public static function fromEntities(User $user, ?UserReputation $reputation): self
    {
        return new self(
            totalReports: $user->getTotalReports(),
            validatedReports: $user->getValidatedReports(),
            rejectedReports: $user->getRejectedReports(),
            reputationScore: $reputation?->getScore() ?? $user->getReputationScore(),
        );
    }

    /** @return array<string, int|float|bool> */
    public function toArray(): array
    {
        return [
            'totalReports' => $this->totalReports,
            'validatedReports' => $this->validatedReports,
            'rejectedReports' => $this->rejectedReports,
            'reputationScore' => $this->reputationScore,
            'reputationActive' => false,
        ];
    }
}
