<?php

declare(strict_types=1);

namespace App\Service;

interface CircuitBreakerInterface
{
    public function recordSuccess(): void;

    public function recordFailure(): void;

    public function isAvailable(): bool;

    public function getFailureRate(): float;

    public function getTotalRequests(): int;

    public function reset(): void;
}
