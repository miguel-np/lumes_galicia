<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\Observability\SentryDiscardTelemetry;
use App\Service\Observability\SentryPrivacyFilter;
use Monolog\Level;
use Monolog\LogRecord;
use Sentry\ClientInterface;
use Sentry\Event;
use Sentry\Monolog\ExceptionToSentryIssueHandler;
use Sentry\Monolog\LogToSentryIssueHandler;
use Sentry\SentrySdk;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SentryHandlerConfigurationTest extends KernelTestCase
{
    public function testHandlersRetainErrorThresholdWithoutSendingEvents(): void
    {
        self::bootKernel();
        foreach ([LogToSentryIssueHandler::class, ExceptionToSentryIssueHandler::class] as $class) {
            $handler = self::getContainer()->get($class);
            self::assertInstanceOf($class, $handler);
            self::assertSame(Level::Error, $handler->getLevel());
            self::assertFalse($handler->isHandling(new LogRecord(new \DateTimeImmutable(), 'test', Level::Warning, 'synthetic')));
            self::assertTrue($handler->isHandling(new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'synthetic')));
        }
    }

    public function testBothHandlersCaptureExactlyOneAppropriateErrorWithoutTransport(): void
    {
        self::bootKernel();
        $messageHandler = self::getContainer()->get(LogToSentryIssueHandler::class);
        $exceptionHandler = self::getContainer()->get(ExceptionToSentryIssueHandler::class);
        self::assertInstanceOf(LogToSentryIssueHandler::class, $messageHandler);
        self::assertInstanceOf(ExceptionToSentryIssueHandler::class, $exceptionHandler);
        $client = $this->createMock(ClientInterface::class);
        $exception = new \RuntimeException('synthetic exception');
        $client->expects(self::once())->method('captureEvent')->with(self::callback(static fn (Event $event): bool => 'synthetic message' === $event->getMessage()));
        $client->expects(self::once())->method('captureException')->with($exception);
        $previous = SentrySdk::getGlobalScope()->getClient();
        SentrySdk::getGlobalScope()->setClient($client);

        try {
            foreach ([
                new LogRecord(new \DateTimeImmutable(), 'test', Level::Warning, 'synthetic warning'),
                new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'synthetic message'),
                new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'synthetic message', ['exception' => $exception]),
            ] as $record) {
                $messageHandler->handle($record);
                $exceptionHandler->handle($record);
            }
        } finally {
            SentrySdk::getGlobalScope()->setClient($previous);
        }
    }

    public function testDefaultCollectionIsExplicitlyRestricted(): void
    {
        self::bootKernel();
        $client = self::getContainer()->get(ClientInterface::class);
        self::assertInstanceOf(ClientInterface::class, $client);
        $options = $client->getOptions();
        self::assertNull($options->getDsn());
        self::assertSame(0.0, $options->getTracesSampleRate());
        self::assertSame(0, $options->getMaxBreadcrumbs());
        self::assertSame('never', $options->getMaxRequestBodySize());
        self::assertSame(1024, $options->getMaxValueLength());
        self::assertInstanceOf(SentryPrivacyFilter::class, $options->getBeforeSendCallback());
        self::assertInstanceOf(SentryDiscardTelemetry::class, $options->getBeforeSendTransactionCallback());
        self::assertInstanceOf(SentryDiscardTelemetry::class, $options->getBeforeSendCheckInCallback());
        self::assertInstanceOf(SentryDiscardTelemetry::class, $options->getBeforeSendLogCallback());
        self::assertInstanceOf(SentryDiscardTelemetry::class, $options->getBeforeSendMetricCallback());
        $data = $options->getDataCollection();
        self::assertFalse($data->shouldCollectUserInfo());
        self::assertTrue($data->getCookies()->isOff());
        self::assertTrue($data->getHttpHeaders()['request']->isOff());
        self::assertTrue($data->getHttpHeaders()['response']->isOff());
        self::assertSame([], $data->getHttpBodies());
        self::assertTrue($data->getUrlQueryParams()->isOff());
        self::assertSame(['inputs' => false, 'outputs' => false], $data->getGenAi());
        self::assertFalse($data->shouldCollectDatabaseQueryData());
        self::assertFalse($data->shouldCollectQueues());
        self::assertTrue($data->getStackFrameVariables()->isOff());
        self::assertSame(0, $data->getFrameContextLines());
    }
}
