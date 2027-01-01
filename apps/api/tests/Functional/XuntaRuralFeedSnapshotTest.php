<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\IngestXuntaRuralFeedCommand;
use App\Repository\XuntaRuralFeedSnapshotStore;
use App\Service\OfficialData\XuntaRuralFeedContract;
use App\Service\OfficialData\XuntaRuralFeedReader;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class XuntaRuralFeedSnapshotTest extends IsolatedWebTestCase
{
    private const NOTICE = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testRecordsMinimalEvidenceAndRetrievalsWithoutPersistingUnrelatedArticles(): void
    {
        static::createClient();
        $store = self::store();
        $raw = self::feed();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');

        self::assertTrue($store->record($raw, $at));
        self::assertFalse($store->record($raw, $at));
        self::assertFalse($store->record($raw, $at->modify('+1 minute')));
        $db = static::entityManager()->getConnection();
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_snapshots'));
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));
        $row = $db->fetchAssociative('SELECT * FROM xunta_rural_feed_snapshots');
        self::assertIsArray($row);
        self::assertSame(hash('sha256', $raw), $row['sha256']);
        self::assertSame(XuntaRuralFeedContract::SOURCE_URL, $row['source_url']);
        self::assertSame('limited_recent_news', $row['coverage']);
        self::assertSame(2, (int) $row['item_count']);
        self::assertSame(1, (int) $row['candidate_count']);
        self::assertSame([['notice_id' => '012345', 'source_url' => self::NOTICE, 'published_at' => '2026-12-30T14:31:32+00:00']], json_decode((string) $row['candidates'], true, 8, JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('raw_document', $row);
        self::assertStringNotContainsString('Privado Ficticio', json_encode($row, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Texto arbitrario', json_encode($row, JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('active_fires', $row);
    }

    public function testZeroCandidatesIsPartialCoverageNotZeroFires(): void
    {
        static::createClient();
        self::assertTrue(self::store()->record(self::feed('Prevención de incendios forestais'), new \DateTimeImmutable('2027-01-01T10:00:00Z')));
        $db = static::entityManager()->getConnection();
        self::assertSame('limited_recent_news', $db->fetchOne('SELECT coverage FROM xunta_rural_feed_snapshots'));
        self::assertSame(0, (int) $db->fetchOne('SELECT candidate_count FROM xunta_rural_feed_snapshots'));
        self::assertSame(2, (int) $db->fetchOne('SELECT item_count FROM xunta_rural_feed_snapshots'));
    }

    public function testMalformedSourceAndUnavailableResponseDoNotMutatePriorEvidence(): void
    {
        static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store->record(self::feed(), $at);

        try {
            $store->record('<rss>', $at->modify('+1 minute'));
            self::fail('Malformed RSS accepted.');
        } catch (\UnexpectedValueException) {
            self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));
        }
        $http = new MockHttpClient(new MockResponse('Unavailable', ['http_code' => 503]));
        $command = new CommandTester(new IngestXuntaRuralFeedCommand(self::reader($http), $store));
        self::assertSame(1, $command->execute([]));
        self::assertSame('{"status":"unavailable"}', trim($command->getDisplay()));
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_snapshots'));
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));
    }

    public function testConflictingStoredMetadataCannotBeOverwrittenOrAcceptedAsFreshRetrieval(): void
    {
        static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store->record(self::feed(), $at);
        $db = static::entityManager()->getConnection();
        $db->executeStatement("UPDATE xunta_rural_feed_snapshots SET candidates = '[{\"notice_id\":\"999999\"}]'::jsonb");

        try {
            $store->record(self::feed(), $at->modify('+1 minute'));
            self::fail('Conflicting snapshot accepted.');
        } catch (\UnexpectedValueException) {
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));
            self::assertStringContainsString('999999', (string) $db->fetchOne('SELECT candidates::text FROM xunta_rural_feed_snapshots'));
        }
    }

    public function testCommandChecksSandboxBeforeNetworkAndEmitsNoRawBody(): void
    {
        static::createClient();
        $http = new MockHttpClient(self::response());
        $denied = new CommandTester(new IngestXuntaRuralFeedCommand(self::reader($http), new XuntaRuralFeedSnapshotStore(static::entityManager()->getConnection(), new XuntaRuralFeedContract(), 'prod')));
        self::assertSame(1, $denied->execute([]));
        self::assertSame(0, $http->getRequestsCount());

        $command = new CommandTester(new IngestXuntaRuralFeedCommand(self::reader($http), self::store()));
        self::assertSame(0, $command->execute([]));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('stored', $result['status']);
        self::assertSame('limited_recent_news', $result['coverage']);
        self::assertSame(1, $result['candidate_count']);
        self::assertStringNotContainsString('Texto arbitrario', $command->getDisplay());
        self::assertSame(1, $http->getRequestsCount());
    }

    private static function store(): XuntaRuralFeedSnapshotStore
    {
        return new XuntaRuralFeedSnapshotStore(static::entityManager()->getConnection(), new XuntaRuralFeedContract(), 'test');
    }

    private static function reader(MockHttpClient $http): XuntaRuralFeedReader
    {
        return new XuntaRuralFeedReader($http, new XuntaRuralFeedContract(), 'test', new MockClock('2027-01-01T10:00:00Z'));
    }

    private static function response(): MockResponse
    {
        return new MockResponse(self::feed(), ['http_code' => 200, 'response_headers' => ['Content-Type: application/rss+xml; charset=UTF-8']]);
    }

    private static function feed(string $title = 'Extinguido un incendio forestal no concello ficticio'): string
    {
        $other = str_replace('012345', '012346', self::NOTICE);

        return '<rss version="2.0"><channel><title>RSS do Portal da Xunta de Galicia</title><link>https://www.xunta.gal/</link><description>Novas da Xunta - C. do Medio Rural</description><language>gl</language><item><title>'.$title.'</title><link>'.self::NOTICE.'</link><guid>'.self::NOTICE.'</guid><description>Texto arbitrario</description><pubDate>Wed, 30 Dec 2026 15:31:32 +0100</pubDate></item><item><title>Privado Ficticio</title><link>'.$other.'</link><guid>'.$other.'</guid><description>Texto arbitrario</description><pubDate>Tue, 29 Dec 2026 11:00:00 +0100</pubDate></item></channel></rss>';
    }
}
