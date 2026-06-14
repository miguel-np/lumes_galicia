<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: -10)]
final readonly class SecurityHeadersSubscriber
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $csp = "default-src 'none'; "
            . "frame-ancestors 'none'; "
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "script-src 'self'; "
            . "style-src 'self'; "
            . "img-src 'self' data: https://*.s3.amazonaws.com https://*.digitaloceanspaces.com; "
            . "connect-src 'self'; "
            . "media-src 'none'; "
            . "object-src 'none'; "
            . "font-src 'self'; "
            . "manifest-src 'self'; ";

        $env = $_ENV['APP_ENV'] ?? 'prod';
        if ($env === 'dev') {
            $csp = str_replace("script-src 'self'", "script-src 'self' 'unsafe-inline'", $csp);
            $csp = str_replace("style-src 'self'", "style-src 'self' 'unsafe-inline'", $csp);
        }

        $response->headers->set('Content-Security-Policy', $csp);

        if ($env === 'prod') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }
}
