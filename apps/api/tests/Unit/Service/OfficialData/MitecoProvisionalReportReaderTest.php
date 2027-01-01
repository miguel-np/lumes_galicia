<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Command\ReadMitecoProvisionalReportCommand;
use App\Service\OfficialData\MitecoProvisionalReportContract;
use App\Service\OfficialData\MitecoProvisionalReportReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MitecoProvisionalReportReaderTest extends TestCase
{
    public function testOneBoundedFixedSourceReadWithNoRedirects(): void
    {
        $raw = MitecoProvisionalReportContractTest::document();
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($raw): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame('https://www.miteco.gob.es/content/dam/miteco/es/biodiversidad/temas/incendios-forestales/estimacion_provisional.html', $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertTrue($options['verify_host']);
            self::assertTrue($options['verify_peer']);
            self::assertSame(20.0, $options['max_duration']);

            return self::response($raw);
        });
        $result = self::reader($http)->read();
        self::assertSame('2026-01-01T10:00:00+00:00', $result['retrieved_at']);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertSame(33, $result['reported_sinistros']);
        self::assertSame(1, $http->getRequestsCount());
    }

    public function testCommandProvidesSourceAndExplicitUnverifiedCurrentStatus(): void
    {
        $command = new CommandTester(new ReadMitecoProvisionalReportCommand(self::reader(new MockHttpClient(self::response(MitecoProvisionalReportContractTest::document())))));
        self::assertSame(0, $command->execute([]));
        $result = json_decode($command->getDisplay(), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame(MitecoProvisionalReportContract::SOURCE_URL, $result['source_url']);
        self::assertSame('not_established', $result['current_incident_status']);
        self::assertSame('provisional_mixed_ccaa_effis', $result['coverage']);
        self::assertNull($result['reported_herbaceous_ha']);

        $failed = new CommandTester(new ReadMitecoProvisionalReportCommand(self::reader(new MockHttpClient(new MockResponse('Unavailable', ['http_code' => 503])))));
        self::assertSame(1, $failed->execute([]));
        self::assertSame('{"status":"unavailable","current_incident_status":"not_established"}', trim($failed->getDisplay()));
    }

    public function testProductionCannotMakeRequest(): void
    {
        $http = new MockHttpClient(self::response(MitecoProvisionalReportContractTest::document()));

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
        $raw = MitecoProvisionalReportContractTest::document();
        yield [503, 'text/html; charset=UTF-8', $raw];
        yield [302, 'text/html; charset=UTF-8', $raw];
        yield [200, 'application/json; charset=UTF-8', $raw];
        yield [200, 'text/html; charset=ISO-8859-1', $raw];
        yield [200, 'text/html; charset=UTF-8', str_repeat('x', 4194305)];
    }

    private static function reader(MockHttpClient $http, string $environment = 'test'): MitecoProvisionalReportReader
    {
        return new MitecoProvisionalReportReader($http, new MitecoProvisionalReportContract(), $environment, new MockClock('2026-01-01T10:00:00Z'));
    }

    private static function response(string $raw): MockResponse
    {
        return new MockResponse($raw, ['http_code' => 200, 'response_headers' => ['Content-Type: text/html; charset=UTF-8']]);
    }
}
