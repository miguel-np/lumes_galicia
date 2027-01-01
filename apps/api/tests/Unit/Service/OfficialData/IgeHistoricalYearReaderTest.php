<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Command\ReadIgeHistoricalYearCommand;
use App\Service\OfficialData\IgeHistoricalTableValidator;
use App\Service\OfficialData\IgeHistoricalYearContract;
use App\Service\OfficialData\IgeHistoricalYearReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IgeHistoricalYearReaderTest extends TestCase
{
    private const SOURCE = 'https://www.ige.gal/igebdt/igeapi/json/datos/';
    private const REGION_LABELS = ['Galicia', 'A Coruña', 'Lugo', 'Ourense', 'Pontevedra', 'Distrito I - Ferrol ', 'Distrito II - Bergantiños-Mariñas Coruñesas', 'Distrito III - Santiago-Meseta Interior', 'Distrito IV - O Barbanza', 'Distrito V - Fisterra', 'Distrito VI - A Mariña Lucense', 'Distrito VII - A Fonsagrada-Os Ancares', 'Distrito VIII- Terra de Lemos', 'Distrito IX - Lugo-Sarria', 'Distrito X - Terra Chá', 'Distrito XI - O Ribeiro-Arenteiro', 'Distrito XII - Miño-A Arnoia', 'Distrito XIII - Valdeorras-Trives           ', 'Distrito XIV - Verín-Viana', 'Distrito XV - A Limia', 'Distrito XVI - Deza-Tabeirós', 'Distrito XVII - O Condado-A Paradanta', 'Distrito XVIII - Vigo-Baixo Miño', 'Distrito XIX - Caldas-O Salnés'];

    public function testReadsVerifiedDistrictContractAndPreservesOriginalValues(): void
    {
        $payload = self::districtPayload();
        $raw = self::encode($payload);
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($raw): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame(self::SOURCE.'3726/1:2025', $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertTrue($options['verify_peer']);
            self::assertTrue($options['verify_host']);

            return self::response($raw);
        });
        $result = self::reader($http)->read(3726, 2025);
        self::assertSame($payload, $result['data']);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertSame(self::SOURCE.'3726/1:2025', $result['source_url']);
        self::assertSame('2027-01-01T11:00:00+00:00', $result['retrieved_at']);
        self::assertSame(96, $result['row_count']);
        self::assertSame(1, $http->getRequestsCount());
        self::assertStringContainsString('non está certificado', $result['attribution']);
    }

    public function testDocumentRetainsExactOriginalBytesForAuditableStorage(): void
    {
        $raw = self::encode(self::districtPayload());
        $document = self::reader(new MockHttpClient(self::response($raw)))->readDocument(3726, 2025);
        self::assertSame($raw, $document['raw']);
        self::assertSame(hash('sha256', $raw), $document['result']['sha256']);
        self::assertSame(self::districtPayload(), $document['result']['data']);
        self::assertArrayNotHasKey('raw', $document['result']);
    }

    public function testReadsMixedTerritorialLevelsAndDistinguishesMissingFromZero(): void
    {
        $payload = self::municipalPayload();
        $result = self::reader(new MockHttpClient(self::response(self::encode($payload))))->read(238, 2006);
        self::assertSame($payload, $result['data']);
        self::assertSame(1125, $result['row_count']);
        self::assertSame(['0', '0'], array_slice($result['data']['datos'][0], -2));
        self::assertSame(['', '-'], array_slice($result['data']['datos'][1], -2));
    }

    public function testCommandReturnsValidatedPublicSourceDataWithoutWrites(): void
    {
        $payload = self::districtPayload();
        $http = new MockHttpClient(self::response(self::encode($payload)));
        $command = new CommandTester(new ReadIgeHistoricalYearCommand(self::reader($http)));
        self::assertSame(0, $command->execute(['table' => '3726', 'year' => '2025']));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame($payload, $result['data']);
        self::assertSame(1, $http->getRequestsCount());
    }

    public function testCommandRejectsMalformedInputWithNoNetworkCall(): void
    {
        $http = new MockHttpClient(self::response(''));
        $command = new CommandTester(new ReadIgeHistoricalYearCommand(self::reader($http)));
        self::assertSame(1, $command->execute(['table' => '3726', 'year' => '2025ext']));
        self::assertSame('{"status":"unavailable"}', trim($command->getDisplay()));
        self::assertSame(0, $http->getRequestsCount());
    }

    #[DataProvider('invalidRequests')]
    public function testRejectsUnsupportedRequestBeforeAnyNetworkCall(int $table, int $year, string $environment): void
    {
        $http = new MockHttpClient(self::response(''));

        try {
            self::reader($http, $environment)->read($table, $year);
            self::fail('Unsupported request accepted.');
        } catch (\InvalidArgumentException|\LogicException) {
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    /** @return iterable<array{int,int,string}> */
    public static function invalidRequests(): iterable
    {
        yield [999, 2025, 'test'];
        yield [3726, 2006, 'test'];
        yield [3726, 2027, 'test'];
        yield [238, 2007, 'test'];
        yield [238, 2000, 'test'];
        yield [3726, 2025, 'prod'];
    }

    #[DataProvider('invalidResponses')]
    public function testRejectsUnusableProviderResponse(string $raw, string $contentType, int $status): void
    {
        $http = new MockHttpClient(new MockResponse($raw, ['http_code' => $status, 'response_headers' => ['Content-Type: '.$contentType]]));
        $this->expectException(\UnexpectedValueException::class);
        self::reader($http)->read(3726, 2025);
    }

    /** @return iterable<string,array{string,string,int}> */
    public static function invalidResponses(): iterable
    {
        $type = 'text/plain;charset=ISO-8859-1';
        $valid = self::districtPayload();
        yield 'redirect' => [self::encode($valid), $type, 302];
        yield 'provider unavailable' => ['unavailable', $type, 503];
        yield 'wrong content type' => [self::encode($valid), 'text/html;charset=ISO-8859-1', 200];
        yield 'wrong declared encoding' => [self::encode($valid), 'text/plain;charset=UTF-8', 200];
        yield 'invalid JSON' => ['{', $type, 200];
        yield 'empty response' => ['', $type, 200];
        yield 'oversized response' => [str_repeat('x', 2097153), $type, 200];
        $p = $valid;
        array_pop($p['datos']);
        yield 'partial year' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][0][1] = '2024';
        yield 'wrong year' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][0][0] = 'Otra métrica';
        yield 'unknown metric' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][0][3] = 'Lugar ficticio';
        yield 'unknown district' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][0][4] = '1.2';
        yield 'fractional number of fires' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][1] = $p['datos'][0];
        yield 'duplicate key' => [self::encode($p), $type, 200];
        $p = $valid;
        $p['datos'][0] = (object) $p['datos'][0];
        yield 'row object' => [self::encode($p), $type, 200];
    }

    private static function reader(MockHttpClient $http, string $environment = 'test'): IgeHistoricalYearReader
    {
        return new IgeHistoricalYearReader($http, new IgeHistoricalYearContract(new IgeHistoricalTableValidator()), $environment, new MockClock('2027-01-01T11:00:00+00:00'));
    }

    private static function response(string $raw): MockResponse
    {
        return new MockResponse($raw, ['http_code' => 200, 'response_headers' => ['Content-Type: text/plain;charset=ISO-8859-1']]);
    }

    /** @param array<string,mixed> $payload */
    private static function encode(array $payload): string
    {
        $raw = iconv('UTF-8', 'ISO-8859-1', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::assertIsString($raw);

        return $raw;
    }

    /** @return array{variables:list<string>,datos:list<list<string>>} */
    private static function districtPayload(): array
    {
        $rows = [];
        foreach (['Número de incendios forestais', 'Superficie total (ha)', 'Superficie arborada (ha)', 'Superfice rasa (ha)'] as $metric) {
            foreach (self::REGION_LABELS as $region) {
                // Synthetic values, no source observations copied.
                $rows[] = [$metric, '2025', '2025', $region, '123', '123'];
            }
        }

        return ['variables' => ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'Distritos forestais', 'DatoN', 'DatoT'], 'datos' => $rows];
    }

    /** @return array{variables:list<string>,datos:list<list<string>>} */
    private static function municipalPayload(): array
    {
        $regions = ['12', '15', '27', '32', '36'];
        for ($i = 1; $i <= 370; ++$i) {
            $regions[] = sprintf('15%03d', $i);
        }
        $rows = [];
        foreach (['Número de incendios forestais', 'Superficie arborada (Ha)', 'Superfice rasa (Ha)'] as $metric) {
            foreach ($regions as $index => $region) {
                $rows[] = [$metric, '2006', '2006', $region, $region.' Ficticio', 1 === $index ? '' : '0', 1 === $index ? '-' : '0'];
            }
        }

        return ['variables' => ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'CodEspazo', 'Espazo', 'DatoN', 'DatoT'], 'datos' => $rows];
    }
}
