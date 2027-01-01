<?php

declare(strict_types=1);

namespace App\Security\Authentication;

use Symfony\Component\HttpFoundation\RateLimiter\RequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Http\RateLimiter\DefaultLoginRateLimiter;

/** Consume before authentication even on stateless, initially untouched windows. */
final readonly class StrictLoginRateLimiter implements RequestRateLimiterInterface
{
    private DefaultLoginRateLimiter $delegate;

    public function __construct(RateLimiterFactory $globalFactory, RateLimiterFactory $localFactory, #[\SensitiveParameter] string $secret)
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('Login throttling requires a non-empty application secret.');
        }

        $this->delegate = new DefaultLoginRateLimiter($globalFactory, $localFactory, $secret);
    }

    public function consume(Request $request): RateLimit
    {
        return $this->delegate->consume($request);
    }

    public function reset(Request $request): void
    {
        $this->delegate->reset($request);
    }
}
