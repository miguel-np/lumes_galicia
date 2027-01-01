<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final readonly class RefreshTokenRequestGuard implements EventSubscriberInterface
{
    private const LOCK_ATTRIBUTE = '_refresh_token_guard_lock';
    private const ROUTES = ['api_auth_refresh', 'api_auth_revoke'];

    public function __construct(
        private Connection $connection,
        private RateLimiterFactory $apiGlobalLimiter,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['guard', 12], // after routing, before the firewall
            KernelEvents::RESPONSE => ['response', -100],
            KernelEvents::FINISH_REQUEST => ['finish', -100],
        ];
    }

    public function guard(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !in_array($request->attributes->get('_route'), self::ROUTES, true)) {
            return;
        }

        // Credentials must not enter a URL, form field or alternate cookie
        // extractor; only one unambiguous bounded JSON token is accepted.
        if ($request->query->has('refresh_token') || $request->request->has('refresh_token') || $request->cookies->has('refresh_token')
            || 'json' !== $request->getContentTypeFormat() || strlen($request->getContent()) > 4096) {
            $event->setResponse($this->error('Refresh token must be sent in a JSON body', Response::HTTP_BAD_REQUEST));

            return;
        }
        $data = json_decode($request->getContent(), true);
        $token = is_array($data) ? ($data['refresh_token'] ?? null) : null;
        if (!is_string($token) || 1 !== preg_match('/^[a-zA-Z0-9._~-]{32,256}$/D', $token)) {
            $event->setResponse($this->error('Invalid refresh token', Response::HTTP_UNAUTHORIZED));

            return;
        }

        try {
            $limit = $this->apiGlobalLimiter->create($request->getClientIp())->consume();
            if (!$limit->isAccepted()) {
                $event->setResponse($this->error('Too many requests', Response::HTTP_TOO_MANY_REQUESTS));

                return;
            }
            // One database-wide lock per high-entropy token, held across
            // verification, single-use replacement, or revocation. No raw
            // refresh token enters SQL or the lock key.
            $key = 'lumes-refresh:'.hash('sha256', $token);
            $acquired = $this->connection->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(:key, 91347))', ['key' => $key]);
            if (!in_array($acquired, [true, 1, '1', 't', 'true'], true)) {
                $event->setResponse($this->error('Refresh request already in progress', Response::HTTP_CONFLICT));

                return;
            }
            $request->attributes->set(self::LOCK_ATTRIBUTE, $key);
        } catch (\Throwable) {
            $this->logger?->warning('Refresh request guard unavailable.');
            // Fail closed rather than processing a token without its lock.
            $this->connection->close();
            $event->setResponse($this->error('Refresh service unavailable', Response::HTTP_SERVICE_UNAVAILABLE));
        }
    }

    public function response(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (in_array($request->attributes->get('_route'), [...self::ROUTES, 'api_auth_login'], true)) {
            $event->getResponse()->headers->set('Cache-Control', 'no-store');
        }
        $this->release($request);
    }

    public function finish(FinishRequestEvent $event): void
    {
        $this->release($event->getRequest());
    }

    private function release(Request $request): void
    {
        $key = $request->attributes->get(self::LOCK_ATTRIBUTE);
        if (!is_string($key)) {
            return;
        }
        $request->attributes->remove(self::LOCK_ATTRIBUTE);

        try {
            $this->connection->fetchOne('SELECT pg_advisory_unlock(hashtextextended(:key, 91347))', ['key' => $key]);
        } catch (\Throwable) {
            // Closing the dedicated database session releases session locks.
            $this->connection->close();
            $this->logger?->warning('Refresh lock release failed.');
        }
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status, ['Cache-Control' => 'no-store']);
    }
}
