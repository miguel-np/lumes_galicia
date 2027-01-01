<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\CircuitBreakerService;

final class RedisCircuitBreakerTest extends IsolatedWebTestCase
{
    private function url(): string
    {
        $url = $_SERVER['REDIS_URL'] ?? $_ENV['REDIS_URL'] ?? null;
        self::assertIsString($url);
        self::assertContains(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost']);

        return $url;
    }

    private function breaker(string $provider, int $cooldown = 2): CircuitBreakerService
    {
        return new CircuitBreakerService($this->url(), $provider, failureThreshold: 0.3, windowSeconds: 60, cooldownSeconds: $cooldown, minimumRequests: 3, probeSeconds: 2);
    }

    public function testSuccessesAreCountedAndProviderFailuresStayIsolated(): void
    {
        static::createClient();
        $provider = 'test-'.bin2hex(random_bytes(8));
        $a = $this->breaker($provider);
        $b = $this->breaker($provider);
        $other = $this->breaker($provider.'-other');

        try {
            for ($i = 0; $i < 9; ++$i) {
                self::assertTrue($a->isAvailable());
                $a->recordSuccess();
            }
            $b->recordFailure();
            self::assertSame(10, $a->getTotalRequests());
            self::assertSame(0.1, $a->getFailureRate());
            self::assertTrue($a->isAvailable());
            for ($i = 0; $i < 5; ++$i) {
                $a->recordFailure();
            }
            self::assertFalse($b->isAvailable());
            self::assertTrue($other->isAvailable());
            self::assertSame(0, $other->getTotalRequests());
        } finally {
            $a->reset();
            $other->reset();
        }
    }

    public function testHalfOpenAllowsExactlyOneProbeAndLateSuccessCannotCloseIt(): void
    {
        static::createClient();
        $provider = 'test-'.bin2hex(random_bytes(8));
        $a = $this->breaker($provider, 1);
        $b = $this->breaker($provider, 1);
        $late = $this->breaker($provider, 1);

        try {
            self::assertTrue($late->isAvailable());
            for ($i = 0; $i < 3; ++$i) {
                $a->recordFailure();
            }
            self::assertFalse($b->isAvailable());
            $late->recordSuccess();
            self::assertFalse($a->isAvailable());
            sleep(1);
            self::assertTrue($a->isAvailable());
            self::assertFalse($b->isAvailable());
            $a->recordSuccess();
            self::assertTrue($b->isAvailable());
            self::assertSame(0, $b->getTotalRequests());
            for ($i = 0; $i < 3; ++$i) {
                $b->recordFailure();
            }
            sleep(1);
            self::assertTrue($b->isAvailable());
            self::assertFalse($a->isAvailable());
            $b->recordFailure();
            self::assertFalse($a->isAvailable());
        } finally {
            $a->reset();
        }
    }

    public function testThresholdEqualToThirtyPercentRemainsClosedAndOutageFailsClosed(): void
    {
        static::createClient();
        $breaker = $this->breaker('test-'.bin2hex(random_bytes(8)));

        try {
            for ($i = 0; $i < 7; ++$i) {
                $breaker->recordSuccess();
            }
            for ($i = 0; $i < 3; ++$i) {
                $breaker->recordFailure();
            }
            self::assertSame(10, $breaker->getTotalRequests());
            self::assertSame(0.3, $breaker->getFailureRate());
            self::assertTrue($breaker->isAvailable());
        } finally {
            $breaker->reset();
        }
        $unavailable = new CircuitBreakerService('redis://127.0.0.1:1', 'synthetic-unavailable');
        self::assertFalse($unavailable->isAvailable());
    }

    public function testWindowExpiresAndAbandonedProbeDoesNotPermanentlyBlockWorker(): void
    {
        static::createClient();
        $provider = 'test-'.bin2hex(random_bytes(8));
        $breaker = new CircuitBreakerService($this->url(), $provider, failureThreshold: 0.3, windowSeconds: 1, cooldownSeconds: 1, minimumRequests: 1, probeSeconds: 1);

        try {
            $breaker->recordSuccess();
            sleep(2);
            self::assertSame(0, $breaker->getTotalRequests());
            $breaker->recordFailure();
            self::assertFalse($breaker->isAvailable());
            sleep(2);
            self::assertTrue($breaker->isAvailable());
            self::assertFalse($breaker->isAvailable());
            // The caller abandoned the probe without recording a result.
            sleep(2);
            self::assertTrue($breaker->isAvailable());
            $breaker->recordSuccess();
            self::assertTrue($breaker->isAvailable());
        } finally {
            $breaker->reset();
        }
    }
}
