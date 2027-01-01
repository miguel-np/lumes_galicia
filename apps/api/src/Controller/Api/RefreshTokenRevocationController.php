<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class RefreshTokenRevocationController
{
    public function __construct(
        private RefreshTokenManagerInterface $tokens,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function revoke(Request $request): Response
    {
        // The pre-firewall request guard validates and serializes possession
        // of this token. Return the same result for unknown and revoked tokens.
        $data = json_decode($request->getContent(), true);
        $token = is_array($data) ? ($data['refresh_token'] ?? null) : null;
        if (!is_string($token)) {
            return new JsonResponse(['error' => 'Invalid refresh token'], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store']);
        }

        try {
            $stored = $this->tokens->get($token);
            if (null !== $stored) {
                $this->tokens->delete($stored);
            }

            return new Response(null, Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
        } catch (\Throwable) {
            $this->logger?->warning('Refresh revocation unavailable.');

            return new JsonResponse(['error' => 'Refresh service unavailable'], Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
        }
    }
}
