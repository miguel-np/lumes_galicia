<?php

declare(strict_types=1);

namespace App\Tests\Unit\Monolog;

use App\Monolog\RequestIdProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class RequestIdProcessorTest extends TestCase
{
    public function testAddsRequestIdToMonologThreeRecord(): void
    {
        $stack = new RequestStack();
        $request = new Request();
        $request->attributes->set('request_id', 'synthetic-request-id');
        $stack->push($request);
        $record = new LogRecord(new \DateTimeImmutable(), 'test', Level::Info, 'test', extra: ['existing' => true]);
        $processed = (new RequestIdProcessor($stack))($record);

        self::assertSame(['existing' => true, 'request_id' => 'synthetic-request-id'], $processed->extra);
    }

    public function testWorksWithoutAnHttpRequest(): void
    {
        $record = new LogRecord(new \DateTimeImmutable(), 'test', Level::Info, 'test');
        self::assertSame($record, (new RequestIdProcessor(new RequestStack()))($record));
    }
}
