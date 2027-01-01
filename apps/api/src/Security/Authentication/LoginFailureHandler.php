<?php

declare(strict_types=1);

namespace App\Security\Authentication;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final readonly class LoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private AuthenticationFailureHandlerInterface $delegate, private ?LoggerInterface $logger = null)
    {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if (!$exception instanceof TooManyLoginAttemptsAuthenticationException) {
            return $this->delegate->onAuthenticationFailure($request, $exception);
        }

        $minutes = (int) ($exception->getMessageData()['%minutes%'] ?? 1);
        $retryAfter = max(1, $minutes * 60);
        // Never log a submitted identifier, an IP address or credentials.
        $this->logger?->warning('Login throttling limit reached');

        return new JsonResponse([
            'code' => Response::HTTP_TOO_MANY_REQUESTS,
            'message' => 'Too many login attempts. Please try again later.',
        ], Response::HTTP_TOO_MANY_REQUESTS, [
            'Retry-After' => (string) $retryAfter,
            'Cache-Control' => 'no-store',
        ]);
    }
}
