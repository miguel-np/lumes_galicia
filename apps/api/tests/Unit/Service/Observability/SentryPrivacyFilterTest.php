<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Observability;

use App\Service\Observability\SentryPrivacyFilter;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

final class SentryPrivacyFilterTest extends TestCase
{
    public function testItKeepsErrorTypeButDiscardsPrivatePayloads(): void
    {
        $event = Event::createEvent();
        $event->setMessage('Private synthetic description', ['synthetic'], 'Private formatted synthetic description');
        $event->setRequest(['url' => 'https://example.invalid/?location=42.1234', 'data' => 'synthetic']);
        $event->setUser(UserDataBag::createFromArray(['email' => 'synthetic@example.invalid']));
        $event->setExtra(['monolog.context' => ['location' => 'synthetic'], 'monolog.extra' => ['token' => 'synthetic']]);
        $event->setTags(['report' => 'synthetic']);
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException('Private synthetic exception'))]);

        $filtered = (new SentryPrivacyFilter())($event);

        self::assertSame('Application error; details retained locally', $filtered->getMessage());
        self::assertSame([], $filtered->getMessageParams());
        self::assertNull($filtered->getMessageFormatted());
        self::assertSame([], $filtered->getRequest());
        self::assertNull($filtered->getUser());
        self::assertSame([], $filtered->getExtra());
        self::assertSame([], $filtered->getTags());
        self::assertSame(\RuntimeException::class, $filtered->getExceptions()[0]->getType());
        self::assertSame('Exception details retained locally', $filtered->getExceptions()[0]->getValue());
    }
}
