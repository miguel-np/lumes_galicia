<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Monolog\Level;
use Monolog\LogRecord;
use Sentry\Monolog\Handler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SentryHandlerConfigurationTest extends KernelTestCase
{
    public function testHandlerRetainsErrorThresholdWithoutSendingEvents(): void
    {
        self::bootKernel();
        $handler = self::getContainer()->get(Handler::class);

        self::assertInstanceOf(Handler::class, $handler);
        self::assertSame(Level::Error, $handler->getLevel());
        self::assertFalse($handler->isHandling(new LogRecord(new \DateTimeImmutable(), 'test', Level::Warning, 'synthetic')));
        self::assertTrue($handler->isHandling(new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'synthetic')));
    }
}
