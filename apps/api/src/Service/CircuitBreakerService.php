<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use Psr\Log\LoggerInterface;

use function count;

final class CircuitBreakerService implements CircuitBreakerInterface
{
    private array $failureTimestamps     = [];
    private bool $isOpen                 = false;
    private ?DateTimeImmutable $openedAt = null;

    public function __construct(
        private readonly float $failureThreshold = 0.3,
        private readonly int $windowSeconds = 300,
        private readonly int $cooldownSeconds = 600,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function recordSuccess(): void
    {
        $this->logger?->debug('Circuit breaker: recording success');

        if ($this->isOpen && $this->canAttemptReset()) {
            $this->reset();
        }
    }

    public function recordFailure(): void
    {
        $this->logger?->warning('Circuit breaker: recording failure');

        $this->failureTimestamps[] = time();
        $this->pruneOldFailures();

        if (!$this->isOpen && $this->shouldOpen()) {
            $this->open();
        }
    }

    public function isAvailable(): bool
    {
        if (!$this->isOpen) {
            return true;
        }

        if ($this->canAttemptReset()) {
            $this->logger?->info('Circuit breaker: attempting reset after cooldown');
            $this->reset();

            return true;
        }

        return false;
    }

    public function getFailureRate(): float
    {
        $this->pruneOldFailures();
        $total = max($this->getTotalRequests(), 1);

        return count($this->failureTimestamps) / $total;
    }

    public function getTotalRequests(): int
    {
        return count($this->failureTimestamps);
    }

    public function reset(): void
    {
        $this->logger?->info('Circuit breaker: resetting');
        $this->failureTimestamps = [];
        $this->isOpen            = false;
        $this->openedAt          = null;
    }

    private function shouldOpen(): bool
    {
        $total       = max($this->getTotalRequests(), 1);
        $failureRate = count($this->failureTimestamps) / $total;

        return $failureRate >= $this->failureThreshold;
    }

    private function open(): void
    {
        $this->logger?->critical('Circuit breaker: opening circuit');
        $this->isOpen   = true;
        $this->openedAt = new DateTimeImmutable();
    }

    private function canAttemptReset(): bool
    {
        if ($this->openedAt === null) {
            return true;
        }

        $elapsed = time() - $this->openedAt->getTimestamp();

        return $elapsed >= $this->cooldownSeconds;
    }

    private function pruneOldFailures(): void
    {
        $cutoff                  = time() - $this->windowSeconds;
        $this->failureTimestamps = array_values(
            array_filter($this->failureTimestamps, static fn (int $ts) => $ts >= $cutoff)
        );
    }
}
