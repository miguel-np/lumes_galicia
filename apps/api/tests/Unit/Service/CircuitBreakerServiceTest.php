<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\CircuitBreakerService;
use PHPUnit\Framework\TestCase;

class CircuitBreakerServiceTest extends TestCase
{
    private CircuitBreakerService $service;

    protected function setUp(): void
    {
        $this->service = new CircuitBreakerService(
            failureThreshold: 0.3,
            windowSeconds: 300,
            cooldownSeconds: 600,
        );
    }

    public function testItIsAvailableInitially(): void
    {
        $this->assertTrue($this->service->isAvailable());
    }

    public function testItOpensAfterEnoughFailures(): void
    {
        $this->service->recordFailure();
        $this->service->recordFailure();
        $this->service->recordFailure();
        $this->service->recordFailure();

        $this->assertFalse($this->service->isAvailable());
    }

    public function testItResetsAfterCooldown(): void
    {
        // Open the circuit with failures
        for ($i = 0; $i < 5; ++$i) {
            $this->service->recordFailure();
        }

        $this->assertFalse($this->service->isAvailable());

        // Use a service with very short cooldown (1 second)
        $service = new CircuitBreakerService(
            failureThreshold: 0.3,
            windowSeconds: 300,
            cooldownSeconds: 0,
        );

        for ($i = 0; $i < 5; ++$i) {
            $service->recordFailure();
        }

        $this->assertTrue($service->isAvailable());
    }

    public function testItRecordsSuccessDoesNotAffectOpenState(): void
    {
        // Open the circuit
        for ($i = 0; $i < 5; ++$i) {
            $this->service->recordFailure();
        }

        $this->assertFalse($this->service->isAvailable());

        // Recording success on an open circuit should not close it
        // (only canAttemptReset can allow closing)
        $this->service->recordSuccess();

        $this->assertFalse($this->service->isAvailable());
    }

    public function testItCalculatesFailureRate(): void
    {
        $this->service->recordFailure();
        $this->service->recordFailure();

        $rate = $this->service->getFailureRate();

        $this->assertSame(1.0, $rate);
    }

    public function testItResetsManually(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->service->recordFailure();
        }

        $this->assertFalse($this->service->isAvailable());

        $this->service->reset();

        $this->assertTrue($this->service->isAvailable());
        $this->assertSame(0, $this->service->getTotalRequests());
        $this->assertSame(0.0, $this->service->getFailureRate());
    }

    public function testGetTotalRequestsReturnsFailureCount(): void
    {
        $this->service->recordFailure();
        $this->service->recordFailure();
        $this->service->recordFailure();

        $this->assertSame(3, $this->service->getTotalRequests());
    }

    public function testFailureRateWithNoFailures(): void
    {
        $this->assertSame(0.0, $this->service->getFailureRate());
    }
}
