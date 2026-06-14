<?php

declare(strict_types=1);

namespace App\Service\Reputation;

use App\Entity\User;
use App\Entity\UserReputation;

interface ReputationServiceInterface
{
    public function calculateUserScore(User $user): float;

    public function updateReputation(User $user): UserReputation;

    public function recordValidatedReport(User $user): void;

    public function recordRejectedReport(User $user): void;

    public function getReputationWeight(float $reputationScore): float;
}
