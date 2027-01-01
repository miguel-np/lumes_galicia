<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * One breaker per provider. Redis owns the counters and half-open lease so
 * request workers and CLI consumers share the same admission decision.
 */
final class CircuitBreakerService implements CircuitBreakerInterface
{
    private ?\Redis $redis = null;
    private ?string $probeToken = null;
    private ?int $probeLocalDeadline = null;

    // Fixed-size counters per wall-clock second, rather than one key/member
    // per HTTP request. Redis time keeps all workers on the same clock.
    private const SCRIPT = <<<'LUA'
        local op = ARGV[1]
        local window = tonumber(ARGV[2])
        local cooldown = tonumber(ARGV[3])
        local threshold = tonumber(ARGV[4])
        local minRequests = tonumber(ARGV[5])
        local probeSeconds = tonumber(ARGV[6])
        local token = ARGV[7]
        local now = tonumber(redis.call('TIME')[1])

        local function counts()
            local total = 0
            local failures = 0
            local entries = redis.call('HGETALL', KEYS[2])
            for i = 1, #entries, 2 do
                local field = entries[i]
                local sec = tonumber(string.sub(field, 3))
                if not sec or sec <= now - window then
                    redis.call('HDEL', KEYS[2], field)
                else
                    local n = tonumber(entries[i + 1])
                    total = total + n
                    if string.sub(field, 1, 1) == 'f' then failures = failures + n end
                end
            end
            return {total, failures}
        end

        if op == 'reset' then
            redis.call('DEL', KEYS[1], KEYS[2])
            return 1
        end
        if op == 'metrics' then return counts() end

        local openUntil = tonumber(redis.call('HGET', KEYS[1], 'until') or '0')
        local deadline = tonumber(redis.call('HGET', KEYS[1], 'probe_until') or '0')
        local owner = redis.call('HGET', KEYS[1], 'probe_owner')

        if op == 'acquire' then
            if openUntil == 0 then return 'closed' end
            if now < openUntil or now < deadline then return 'blocked' end
            redis.call('HSET', KEYS[1], 'probe_owner', token, 'probe_until', now + probeSeconds)
            return 'probe'
        end

        local failure = op == 'failure'
        if token ~= '' and owner == token and now < deadline then
            if failure then
                redis.call('HSET', KEYS[1], 'until', now + cooldown)
                redis.call('HDEL', KEYS[1], 'probe_owner', 'probe_until')
                redis.call('DEL', KEYS[2])
            else
                redis.call('DEL', KEYS[1], KEYS[2])
            end
            return 1
        end

        -- A late result from an earlier request cannot close or move an
        -- already-open breaker or claim another worker's half-open probe.
        if openUntil ~= 0 then return 1 end

        redis.call('HINCRBY', KEYS[2], (failure and 'f:' or 's:') .. now, 1)
        redis.call('EXPIRE', KEYS[2], window + 1)
        local c = counts()
        if c[1] >= minRequests and c[2] / c[1] > threshold then
            redis.call('HSET', KEYS[1], 'until', now + cooldown)
            redis.call('HDEL', KEYS[1], 'probe_owner', 'probe_until')
        end
        return 1
        LUA;

    public function __construct(
        private readonly string $redisUrl,
        private readonly string $provider,
        private readonly float $failureThreshold = 0.3,
        private readonly int $windowSeconds = 60,
        private readonly int $cooldownSeconds = 600,
        private readonly int $minimumRequests = 5,
        private readonly int $probeSeconds = 60,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $environment = 'local',
    ) {
        if (1 !== preg_match('/^[a-z0-9_-]{1,60}$/D', $provider) || 1 !== preg_match('/^[a-zA-Z0-9_-]{1,30}$/D', $environment)
            || $failureThreshold <= 0.0 || $failureThreshold >= 1.0
            || $windowSeconds < 1 || $windowSeconds > 3600 || $cooldownSeconds < 1
            || $minimumRequests < 1 || $probeSeconds < 1 || $probeSeconds > 600) {
            throw new \InvalidArgumentException('Invalid circuit breaker configuration.');
        }
    }

    public function isAvailable(): bool
    {
        if (null !== $this->probeToken) {
            if (null !== $this->probeLocalDeadline && hrtime(true) < $this->probeLocalDeadline) {
                return false;
            }
            // A long-running worker may abandon a probe. The Redis lease is
            // authoritative; do not retain a stale process-local claim forever.
            $this->probeToken = null;
            $this->probeLocalDeadline = null;
        }

        try {
            $token = bin2hex(random_bytes(16));
            $result = $this->operation('acquire', $token);
            if ('probe' === $result) {
                $this->probeToken = $token;
                $this->probeLocalDeadline = hrtime(true) + $this->probeSeconds * 1_000_000_000;

                return true;
            }

            return 'closed' === $result;
        } catch (\Throwable) {
            // If distributed state cannot be checked, do not call the remote
            // provider. Logs must not contain connection credentials.
            $this->logger?->warning('Circuit breaker state unavailable for {provider}.', ['provider' => $this->provider]);

            return false;
        }
    }

    public function recordSuccess(): void
    {
        $this->record('success');
    }

    public function recordFailure(): void
    {
        $this->record('failure');
    }

    private function record(string $operation): void
    {
        $token = $this->probeToken ?? '';
        $this->probeToken = null;

        try {
            $this->operation($operation, $token);
        } catch (\Throwable) {
            $this->logger?->warning('Circuit breaker result unavailable for {provider}.', ['provider' => $this->provider]);
        }
    }

    public function getFailureRate(): float
    {
        [$total, $failures] = $this->metrics();

        return 0 === $total ? 0.0 : $failures / $total;
    }

    public function getTotalRequests(): int
    {
        return $this->metrics()[0];
    }

    public function reset(): void
    {
        $this->probeToken = null;
        $this->probeLocalDeadline = null;
        $this->operation('reset', '');
    }

    /** @return array{int, int} */
    private function metrics(): array
    {
        $result = $this->operation('metrics', '');
        if (!is_array($result) || !isset($result[0], $result[1]) || !is_int($result[0]) || !is_int($result[1])) {
            throw new \RuntimeException('Circuit breaker metrics unavailable.');
        }

        return [$result[0], $result[1]];
    }

    private function operation(string $op, string $token): mixed
    {
        try {
            if (null === $this->redis) {
                $connection = RedisAdapter::createConnection($this->redisUrl, [
                    'class' => \Redis::class,
                    'timeout' => 1,
                    'read_timeout' => 1,
                    'lazy' => false,
                ]);
                if (!$connection instanceof \Redis) {
                    throw new \RuntimeException('Redis connection unavailable.');
                }
                $this->redis = $connection;
            }
            $prefix = 'lumes:circuit:v1:{'.$this->environment.':'.$this->provider.'}:';
            $result = $this->redis->eval(self::SCRIPT, [
                $prefix.'state',
                $prefix.'counts',
                $op,
                (string) $this->windowSeconds,
                (string) $this->cooldownSeconds,
                (string) $this->failureThreshold,
                (string) $this->minimumRequests,
                (string) $this->probeSeconds,
                $token,
            ], 2);
            if (false === $result) {
                throw new \RuntimeException('Redis circuit operation unavailable.');
            }

            return $result;
        } catch (\Throwable) {
            try {
                $this->redis?->close();
            } catch (\Throwable) {
            }
            $this->redis = null;

            throw new \RuntimeException('Circuit breaker state unavailable.');
        }
    }
}
