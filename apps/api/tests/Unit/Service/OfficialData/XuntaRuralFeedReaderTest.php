<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Command\ReadXuntaRuralFeedCommand;
use App\Service\OfficialData\XuntaRuralFeedContract;
use App\Service\OfficialData\XuntaRuralFeedReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class XuntaRuralFeedReaderTest extends TestCase
{
    private const RAW = '<rss version="2.0"><channel><title>RSS do Portal da Xunta de Galicia</title><link>https://www.xunta.gal/</link><description>Novas da Xunta - C. do Medio Rural</description><language>gl</language><item><title>Nota ficticia</title><link>https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/nota-ficticia</link><guid>https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/nota-ficticia</guid><pubDate>Wed, 30 Dec 2026 15:31:32 +0100</pubDate></item></channel></rss>';

    public function testReadsOnlyFixedOfficialRssWithBoundedTlsAndNoRedirects(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame(XuntaRuralFeedContract::SOURCE_URL, $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertTrue($options['verify_host']);
            self::assertTrue($options['verify_peer']);
            self::assertSame(20.0, $options['max_duration']);

            return self::response();
        });
        $result = self::reader($http)->read();
        self::assertSame(XuntaRuralFeedContract::SOURCE_URL, $result['source_url']);
        self::assertSame('2027-01-01T19:00:00+00:00', $result['retrieved_at']);
        self::assertSame(hash('sha256', self::RAW), $result['sha256']);
        self::assertSame([], $result['candidates']);
        self::assertSame(1, $http->getRequestsCount());
    }

    public function testCommandShowsCoverageAndReturnsSafeUnavailableOnError(): void
    {
        $command = new CommandTester(new ReadXuntaRuralFeedCommand(self::reader(new MockHttpClient(self::response()))));
        self::assertSame(0, $command->execute([]));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('limited_recent_news', $result['coverage']);
        self::assertSame([], $result['candidates']);

        $failed = new CommandTester(new ReadXuntaRuralFeedCommand(self::reader(new MockHttpClient(new MockResponse('Unavailable', ['http_code' => 503])))));
        self::assertSame(1, $failed->execute([]));
        self::assertSame('{"status":"unavailable"}', trim($failed->getDisplay()));
    }

    public function testProductionCannotMakeRequest(): void
    {
        $http = new MockHttpClient(self::response());

        try {
            self::reader($http, 'prod')->read();
            self::fail('Production request was allowed.');
        } catch (\LogicException) {
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    #[DataProvider('invalidResponses')]
    public function testRefusesUnusableResponse(int $status, string $type, string $raw): void
    {
        $this->expectException(\UnexpectedValueException::class);
        self::reader(new MockHttpClient(new MockResponse($raw, ['http_code' => $status, 'response_headers' => ['Content-Type: '.$type]])))->read();
    }

    /** @return iterable<array{int,string,string}> */
    public static function invalidResponses(): iterable
    {
        yield [503, 'application/rss+xml; charset=UTF-8', self::RAW];
        yield [302, 'application/rss+xml; charset=UTF-8', self::RAW];
        yield [200, 'text/html; charset=UTF-8', self::RAW];
        yield [200, 'application/rss+xml; charset=ISO-8859-1', self::RAW];
        yield [200, 'application/rss+xml; charset=UTF-8', str_repeat('x', 2097153)];
    }

    private static function reader(MockHttpClient $http, string $environment = 'test'): XuntaRuralFeedReader
    {
        return new XuntaRuralFeedReader($http, new XuntaRuralFeedContract(), $environment, new MockClock('2027-01-01T19:00:00Z'));
    }

    private static function response(): MockResponse
    {
        return new MockResponse(self::RAW, ['http_code' => 200, 'response_headers' => ['Content-Type: application/rss+xml; charset=UTF-8']]);
    }
}
