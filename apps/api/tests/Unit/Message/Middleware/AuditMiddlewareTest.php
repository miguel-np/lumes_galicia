<?php

declare(strict_types=1);

namespace App\Tests\Unit\Message\Middleware;

use App\Entity\AuditEvent;
use App\Message\Command\ScoreReportCommand;
use App\Message\Middleware\AuditMiddleware;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Uid\Uuid;

final class AuditMiddlewareTest extends TestCase
{
    public function testWorkerFailureAuditStoresClassificationAndNeverRawException(): void
    {
        $message = 'private fixture text from provider response';
        $events = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(2))->method('persist')->willReturnCallback(static function (object $event) use (&$events): void {
            self::assertInstanceOf(AuditEvent::class, $event);
            $events[] = $event;
        });
        $stack = $this->createMock(StackInterface::class);
        $next = $this->createMock(MiddlewareInterface::class);
        $next->method('handle')->willThrowException(new \RuntimeException($message));
        $stack->method('next')->willReturn($next);
        $middleware = new AuditMiddleware($em);

        try {
            $middleware->handle(new Envelope(new ScoreReportCommand(Uuid::v7())), $stack);
            self::fail('Worker failure must propagate for retry handling.');
        } catch (\RuntimeException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame('messenger.failure', $events[1]->getEventType());
        self::assertSame(\RuntimeException::class, $events[1]->getEventData()['error_class'] ?? null);
        self::assertStringNotContainsString($message, json_encode($events[1]->getEventData(), JSON_THROW_ON_ERROR));
        self::assertSame($events[0]->getSessionHash(), $events[1]->getSessionHash());
        self::assertNull($events[0]->getIpAddress());
        self::assertNull($events[1]->getIpAddress());
    }

    public function testAuditPersistenceFailureLogsNoPrivateExceptionText(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willThrowException(new \RuntimeException('private fixture text from persistence'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning')->willReturnCallback(static function ($message, array $context = []): void {
            self::assertStringNotContainsString('private fixture text', (string) $message);
            self::assertSame([], $context);
        });
        $stack = $this->createMock(StackInterface::class);
        $next = $this->createMock(MiddlewareInterface::class);
        $envelope = new Envelope(new ScoreReportCommand(Uuid::v7()));
        $next->method('handle')->willReturn($envelope);
        $stack->method('next')->willReturn($next);

        self::assertSame($envelope, (new AuditMiddleware($em, $logger))->handle($envelope, $stack));
    }
}
