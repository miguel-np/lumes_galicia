<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\IngestIgeHistoricalYearCommand;
use App\Repository\IgeHistoricalSnapshotStore;
use App\Service\OfficialData\IgeHistoricalTableValidator;
use App\Service\OfficialData\IgeHistoricalYearContract;
use App\Service\OfficialData\IgeHistoricalYearReader;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IgeHistoricalSnapshotTest extends IsolatedWebTestCase
{
    public function testStoresOriginalBytesAndPreservesDistinctRevisionsWithoutDuplicates(): void
    {
        static::createClient();
        $store = self::store();
        $first = self::raw('7');
        $revision = self::raw('8');
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::assertTrue($store->record(238, 2006, $at, $first));
        self::assertFalse($store->record(238, 2006, $at->modify('+1 minute'), $first));
        self::assertTrue($store->record(238, 2006, $at->modify('+2 minutes'), $revision));
        $db = static::entityManager()->getConnection();
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM ige_historical_snapshots'));
        $row = $db->fetchAssociative("SELECT encode(raw_document, 'base64') AS raw, payload::text AS payload, retrieved_at, source_url, row_count FROM ige_historical_snapshots WHERE sha256 = ?", [hash('sha256', $first)]);
        self::assertIsArray($row);
        self::assertSame($first, base64_decode((string) $row['raw'], true));
        self::assertSame(1125, (int) $row['row_count']);
        self::assertSame($at->getTimestamp(), (new \DateTimeImmutable((string) $row['retrieved_at']))->getTimestamp());
        self::assertSame('https://www.ige.gal/igebdt/igeapi/json/datos/238/1:2006', $row['source_url']);
        $data = json_decode((string) $row['payload'], true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('7', $data['datos'][0][5]);
        self::assertSame('', $data['datos'][1][5]);
        self::assertSame('-', $data['datos'][1][6]);
    }

    public function testCommandPersistsOnlyValidatedSourceAndPreservesItOnFailure(): void
    {
        static::createClient();
        $store = self::store();
        $http = new MockHttpClient([new MockResponse(self::raw('4'), ['response_headers' => ['Content-Type: text/plain;charset=ISO-8859-1']]), new MockResponse('{', ['response_headers' => ['Content-Type: text/plain;charset=ISO-8859-1']])]);
        $reader = new IgeHistoricalYearReader($http, new IgeHistoricalYearContract(new IgeHistoricalTableValidator()), 'test', new MockClock('2027-01-01T12:00:00Z'));
        $command = new CommandTester(new IngestIgeHistoricalYearCommand($reader, $store));
        self::assertSame(0, $command->execute(['table' => '238', 'year' => '2006']));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('stored', $result['status']);
        self::assertArrayNotHasKey('data', $result);
        self::assertArrayNotHasKey('raw', $result);
        self::assertSame(1, $command->execute(['table' => '238', 'year' => '2006']));
        self::assertSame('{"status":"unavailable"}', trim($command->getDisplay()));
        $db = static::entityManager()->getConnection();
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM ige_historical_snapshots'));
        self::assertSame(hash('sha256', self::raw('4')), $db->fetchOne('SELECT sha256 FROM ige_historical_snapshots'));
    }

    public function testStoreRejectsMalformedOrIncompleteDocumentWithoutMutation(): void
    {
        static::createClient();
        $store = self::store();

        try {
            $store->record(238, 2006, new \DateTimeImmutable('2027-01-01T10:00:00Z'), '{"variables":[],"datos":[]}');
            self::fail('Invalid snapshot was persisted.');
        } catch (\UnexpectedValueException) {
            self::assertSame(0, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM ige_historical_snapshots'));
        }
    }

    public function testDatabaseRejectsTamperedOriginalBytes(): void
    {
        static::createClient();
        $store = self::store();
        self::assertTrue($store->record(238, 2006, new \DateTimeImmutable('2027-01-01T10:00:00Z'), self::raw('7')));
        $db = static::entityManager()->getConnection();

        try {
            $db->executeStatement("UPDATE ige_historical_snapshots SET raw_document = decode(?, 'base64')", [base64_encode('changed')]);
            self::fail('Database accepted bytes that mismatch the recorded digest.');
        } catch (DriverException) {
            self::assertSame(hash('sha256', self::raw('7')), $db->fetchOne('SELECT sha256 FROM ige_historical_snapshots'));
        }
    }

    public function testHistoryUsesLatestSuccessfulRetrievalEvenWhenProviderReturnsEarlierContent(): void
    {
        $client = static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $original = self::raw('7');
        $store->record(238, 2006, $at, $original);
        $store->record(238, 2006, $at->modify('+1 minute'), self::raw('8'));
        self::assertFalse($store->record(238, 2006, $at->modify('+2 minutes'), $original));
        $client->request('GET', '/api/official/history/ige?year=2006');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        $result = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('available', $result['status']);
        self::assertSame(hash('sha256', $original), $result['sha256']);
        self::assertSame('2027-01-01T10:02:00+00:00', $result['retrieved_at']);
        self::assertSame(1125, $result['row_count']);
        self::assertSame('7', $result['data']['datos'][0][5]);
        self::assertSame('', $result['data']['datos'][1][5]);
        self::assertSame('-', $result['data']['datos'][1][6]);
        self::assertArrayNotHasKey('raw', $result);
        self::assertSame(3, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM ige_historical_retrievals'));
    }

    public function testHistoryRefusesConflictingSimultaneousSourceRevisionsUntilLaterRetrieval(): void
    {
        $client = static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store->record(238, 2006, $at, self::raw('7'));
        $store->record(238, 2006, $at, self::raw('8'));
        $client->request('GET', '/api/official/history/ige?year=2006');
        self::assertResponseStatusCodeSame(409);
        $result = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('revision_conflict', $result['status']);
        self::assertNull($result['data']);
        self::assertNull($result['row_count']);
        $store->record(238, 2006, $at->modify('+1 minute'), self::raw('8'));
        $client->request('GET', '/api/official/history/ige?year=2006');
        self::assertResponseIsSuccessful();
        $result = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('8', $result['data']['datos'][0][5]);
    }

    public function testHistoryNeverConvertsMissingYearIntoZeroAndRejectsMalformedQuery(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/official/history/ige?year=2025');
        self::assertResponseStatusCodeSame(503);
        $result = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('not_imported', $result['status']);
        self::assertNull($result['row_count']);
        self::assertNull($result['data']);
        foreach (['year[]=2025', 'year=2000', 'year=2025x', ''] as $query) {
            $client->request('GET', '/api/official/history/ige?'.$query);
            self::assertResponseStatusCodeSame(400);
        }
    }

    public function testHistoryUsesOriginalBytesInsteadOfAlterableDerivedJson(): void
    {
        $client = static::createClient();
        self::store()->record(238, 2006, new \DateTimeImmutable('2027-01-01T10:00:00Z'), self::raw('7'));
        static::entityManager()->getConnection()->executeStatement("UPDATE ige_historical_snapshots SET payload = jsonb_set(payload, '{datos,0,5}', CAST(? AS jsonb))", ['"999"']);
        $client->request('GET', '/api/official/history/ige?year=2006');
        self::assertResponseIsSuccessful();
        $result = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('7', $result['data']['datos'][0][5]);
    }

    public function testComparativeSeriesUsesOnlyPublishedRegionalRowsAcrossSourceBreak(): void
    {
        $client = static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(238, 2006, $at, self::raw('7'));
        self::store()->record(3726, 2007, $at, self::districtRaw());
        $client->request('GET', '/api/official/history/ige/series?from=2005&to=2007&region=12');
        self::assertResponseIsSuccessful();
        $view = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('partial', $view['status']);
        self::assertSame('12', $view['region_code']);
        self::assertSame('Galicia', $view['region_label']);
        self::assertSame(2007, $view['source_break_year']);
        self::assertSame([2005, 2006, 2007], array_column($view['years'], 'year'));
        self::assertSame('not_imported', $view['years'][0]['status']);
        self::assertNull($view['years'][0]['data']);
        self::assertSame(1125, $view['years'][1]['row_count']);
        self::assertSame(3, $view['years'][1]['selected_row_count']);
        self::assertSame(['7', '7', '7'], array_column($view['years'][1]['data']['datos'], 5));
        self::assertSame(238, $view['years'][1]['table']);
        self::assertSame(3726, $view['years'][2]['table']);
        self::assertSame(96, $view['years'][2]['row_count']);
        self::assertSame(4, $view['years'][2]['selected_row_count']);
        self::assertSame(['100', '450', '450', '450'], array_column($view['years'][2]['data']['datos'], 4));
        self::assertSame(['Galicia', 'Galicia', 'Galicia', 'Galicia'], array_column($view['years'][2]['data']['datos'], 3));
        self::assertStringContainsString('non está certificado', $view['attribution']);
    }

    public function testComparisonsPreserveMissingProvinceValuesAndNeverAliasMunicipalitiesToDistricts(): void
    {
        $client = static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(238, 2006, $at, self::raw('7'));
        self::store()->record(3726, 2007, $at, self::districtRaw());
        $client->request('GET', '/api/official/history/ige/series?from=2006&to=2007&region=15');
        self::assertResponseIsSuccessful();
        $view = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('available', $view['status']);
        self::assertSame(['', '', ''], array_column($view['years'][0]['data']['datos'], 5));
        self::assertSame(['-', '-', '-'], array_column($view['years'][0]['data']['datos'], 6));
        self::assertSame(['A Coruña', 'A Coruña', 'A Coruña', 'A Coruña'], array_column($view['years'][1]['data']['datos'], 3));
        self::assertSame('25', $view['years'][1]['data']['datos'][0][4]);
        // Current municipality Cerdedo-Cotobade spans two forest districts; a district code or municipality is not a comparable province.
        foreach (['region=36902', 'region=XVI', 'region[]=12', 'region=12&from=2007&to=2006'] as $query) {
            $client->request('GET', '/api/official/history/ige/series?from=2006&to=2007&'.$query);
            self::assertResponseStatusCodeSame(400);
        }
        $client->request('GET', '/api/official/history/ige/series?from=2001&to=9999&region=12');
        self::assertResponseStatusCodeSame(400);
    }

    public function testComparativeSeriesReportsConflictingYearWithoutInventingCounts(): void
    {
        $client = static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(238, 2006, $at, self::raw('7'));
        self::store()->record(238, 2006, $at, self::raw('8'));
        $client->request('GET', '/api/official/history/ige/series?from=2006&to=2006&region=12');
        self::assertResponseStatusCodeSame(503);
        $view = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $view['status']);
        self::assertSame('revision_conflict', $view['years'][0]['status']);
        self::assertNull($view['years'][0]['row_count']);
        self::assertNull($view['years'][0]['selected_row_count']);
        self::assertNull($view['years'][0]['data']);
    }

    private static function districtRaw(): string
    {
        $regions = ['Galicia', 'A Coruña', 'Lugo', 'Ourense', 'Pontevedra', 'Distrito I - Ferrol ', 'Distrito II - Bergantiños-Mariñas Coruñesas', 'Distrito III - Santiago-Meseta Interior', 'Distrito IV - O Barbanza', 'Distrito V - Fisterra', 'Distrito VI - A Mariña Lucense', 'Distrito VII - A Fonsagrada-Os Ancares', 'Distrito VIII- Terra de Lemos', 'Distrito IX - Lugo-Sarria', 'Distrito X - Terra Chá', 'Distrito XI - O Ribeiro-Arenteiro', 'Distrito XII - Miño-A Arnoia', 'Distrito XIII - Valdeorras-Trives           ', 'Distrito XIV - Verín-Viana', 'Distrito XV - A Limia', 'Distrito XVI - Deza-Tabeirós', 'Distrito XVII - O Condado-A Paradanta', 'Distrito XVIII - Vigo-Baixo Miño', 'Distrito XIX - Caldas-O Salnés'];
        $rows = [];
        foreach (['Número de incendios forestais', 'Superficie total (ha)', 'Superficie arborada (ha)', 'Superfice rasa (ha)'] as $metric) {
            foreach ($regions as $index => $region) {
                // Synthetic overlapping parent and child rows, not official observed figures.
                $value = 0 === $index ? ('Número de incendios forestais' === $metric ? '100' : '450') : ($index <= 4 ? '25' : '1');
                $rows[] = [$metric, '2007', '2007', $region, $value, $value];
            }
        }
        $raw = iconv('UTF-8', 'ISO-8859-1', json_encode(['variables' => ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'Distritos forestais', 'DatoN', 'DatoT'], 'datos' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::assertIsString($raw);

        return $raw;
    }

    private static function store(): IgeHistoricalSnapshotStore
    {
        $store = static::getContainer()->get(IgeHistoricalSnapshotStore::class);
        self::assertInstanceOf(IgeHistoricalSnapshotStore::class, $store);

        return $store;
    }

    private static function raw(string $value): string
    {
        $regions = ['12', '15', '27', '32', '36'];
        for ($i = 1; $i <= 370; ++$i) {
            $regions[] = sprintf('15%03d', $i);
        }
        $rows = [];
        foreach (['Número de incendios forestais', 'Superficie arborada (Ha)', 'Superfice rasa (Ha)'] as $metric) {
            foreach ($regions as $index => $region) {
                // Synthetic data, no actual source observations.
                $rows[] = [$metric, '2006', '2006', $region, $region.' Ficticio', 1 === $index ? '' : $value, 1 === $index ? '-' : $value];
            }
        }
        $raw = iconv('UTF-8', 'ISO-8859-1', json_encode(['variables' => ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'CodEspazo', 'Espazo', 'DatoN', 'DatoT'], 'datos' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::assertIsString($raw);

        return $raw;
    }
}
