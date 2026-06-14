<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\SecurityHeadersSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class SecurityHeadersSubscriberTest extends TestCase
{
    protected function setUp(): void
    {
        $_ENV['APP_ENV'] = 'test';
    }

    protected function tearDown(): void
    {
        $_ENV['APP_ENV'] = 'test';
    }

    private function createResponseEvent(Response $response, bool $isMainRequest = true): ResponseEvent
    {
        $kernel = $this->createMock(HttpKernelInterface::class);

        return new ResponseEvent(
            $kernel,
            $this->createMock(\Symfony\Component\HttpFoundation\Request::class),
            $isMainRequest ? HttpKernelInterface::MAIN_REQUEST : HttpKernelInterface::SUB_REQUEST,
            $response,
        );
    }

    public function testItSkipsSubRequests(): void
    {
        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response, false);

        $subscriber($event);

        $this->assertFalse($response->headers->has('X-Content-Type-Options'));
    }

    public function testItAddsSecurityHeaders(): void
    {
        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response);

        $subscriber($event);

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('0', $response->headers->get('X-XSS-Protection'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
    }

    public function testItAddsContentSecurityPolicyHeader(): void
    {
        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response);

        $subscriber($event);

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertIsString($csp);
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("style-src 'self'", $csp);
        $this->assertStringContainsString("img-src 'self' data:", $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringContainsString("font-src 'self'", $csp);
    }

    public function testItAddsHstsOnlyInProduction(): void
    {
        $_ENV['APP_ENV'] = 'prod';

        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response);

        $subscriber($event);

        $this->assertSame(
            'max-age=31536000; includeSubDomains',
            $response->headers->get('Strict-Transport-Security')
        );

        $_ENV['APP_ENV'] = 'test';
    }

    public function testItSkipsHstsInNonProduction(): void
    {
        $_ENV['APP_ENV'] = 'dev';

        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response);

        $subscriber($event);

        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function testItRelaxesCspInDevEnvironment(): void
    {
        $_ENV['APP_ENV'] = 'dev';

        $subscriber = new SecurityHeadersSubscriber();
        $response   = new Response();
        $event      = $this->createResponseEvent($response);

        $subscriber($event);

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertIsString($csp);
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);

        $_ENV['APP_ENV'] = 'test';
    }
}
