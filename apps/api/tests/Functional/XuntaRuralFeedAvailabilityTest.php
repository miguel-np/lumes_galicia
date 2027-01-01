<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\ReadXuntaRuralFeedAvailabilityCommand;
use App\Repository\XuntaRuralFeedAvailabilityView;
use App\Repository\XuntaRuralFeedSnapshotStore;
use App\Service\OfficialData\XuntaRuralFeedContract;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class XuntaRuralFeedAvailabilityTest extends IsolatedWebTestCase
{
    private const NOTICE = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testNoEvidenceIsNotImportedAndNeverNoFires(): void
    {
        static::createClient();
        $result = self::view()->view(new \DateTimeImmutable('2027-01-01T10:00:00Z'));

        self::assertSame('not_imported', $result['status']);
        self::assertNull($result['candidate_count']);
        self::assertNull($result['retrieved_at']);
        self::assertArrayNotHasKey('active_fires', $result);
    }

    public function testRecentRetrievalOfOldNewsIsExplicitlyPartialAndZeroCandidatesNotZeroIncidents(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(self::feed(false), $at);
        $result = self::view()->view($at->modify('+2 hours'));

        self::assertSame('available_partial', $result['status']);
        self::assertSame(0, $result['candidate_count']);
        self::assertSame(7200, $result['retrieval_age_seconds']);
        self::assertGreaterThan(86400, $result['latest_publication_age_seconds']);
        self::assertSame('2026-12-30T14:31:32+00:00', $result['latest_published_at']);
    }

    public function testLastSuccessfulRetrievalIsStaleAfterLocalThresholdAndRetainsProvenance(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(self::feed(true), $at);
        $result = self::view()->view($at->modify('+24 hours'));

        self::assertSame('stale', $result['status']);
        self::assertSame(86400, $result['retrieval_age_seconds']);
        self::assertSame(1, $result['candidate_count']);
        self::assertSame(hash('sha256', self::feed(true)), $result['sha256']);
    }

    public function testConflictingLatestRetrievalsDoNotArbitrarilySelectCandidateCount(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(self::feed(true), $at);
        self::store()->record(self::feed(false), $at);

        $result = self::view()->view($at);
        self::assertSame('retrieval_conflict', $result['status']);
        self::assertSame('2027-01-01T10:00:00+00:00', $result['retrieved_at']);
        self::assertNull($result['candidate_count']);
        self::assertNull($result['sha256']);
    }

    public function testMalformedStoredCandidatesAndFutureRetrievalAreUnavailable(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(self::feed(true), $at);

        self::assertSame('unavailable', self::view()->view($at->modify('-1 minute'))['status']);
        static::entityManager()->getConnection()->executeStatement("UPDATE xunta_rural_feed_snapshots SET candidates = '[{\"notice_id\":\"999999\"}]'::jsonb");
        self::assertSame('unavailable', self::view()->view($at)['status']);
        self::assertNull(self::view()->view($at)['candidate_count']);
    }

    public function testCandidateTimestampMustRetainCanonicalSourceFormat(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::store()->record(self::feed(true), $at);
        static::entityManager()->getConnection()->executeStatement("UPDATE xunta_rural_feed_snapshots SET candidates = jsonb_set(candidates, '{0,published_at}', to_jsonb('2026-12-30 14:31:32 UTC'::text))");
        self::assertSame('unavailable', self::view()->view($at)['status']);
    }

    public function testLocalStatusCommandIsReadOnlyAndRejectsProduction(): void
    {
        static::createClient();
        $clock = new MockClock('2027-01-01T10:00:00Z');
        $command = new CommandTester(new ReadXuntaRuralFeedAvailabilityCommand(self::view(), self::store(), $clock));
        self::assertSame(0, $command->execute([]));
        $result = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('not_imported', $result['status']);
        self::assertSame('not_established', $result['current_incident_status']);
        self::assertSame('limited_recent_news', $result['coverage']);
        self::assertSame(0, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));
        self::store()->record(self::feed(false), $clock->now());
        self::assertSame(0, $command->execute([]));
        $available = json_decode($command->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('available_partial', $available['status']);
        self::assertSame('not_established', $available['current_incident_status']);
        self::assertSame(0, $available['candidate_count']);
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_rural_feed_retrievals'));

        $denied = new CommandTester(new ReadXuntaRuralFeedAvailabilityCommand(self::view(), new XuntaRuralFeedSnapshotStore(static::entityManager()->getConnection(), new XuntaRuralFeedContract(), 'prod'), $clock));
        self::assertSame(1, $denied->execute([]));
    }

    private static function view(): XuntaRuralFeedAvailabilityView
    {
        return new XuntaRuralFeedAvailabilityView(static::entityManager()->getConnection());
    }

    private static function store(): XuntaRuralFeedSnapshotStore
    {
        return new XuntaRuralFeedSnapshotStore(static::entityManager()->getConnection(), new XuntaRuralFeedContract(), 'test');
    }

    private static function feed(bool $candidate): string
    {
        $title = $candidate ? 'Extinguido un incendio forestal no concello ficticio' : 'Prevención de incendios forestais';

        return '<rss version="2.0"><channel><title>RSS do Portal da Xunta de Galicia</title><link>https://www.xunta.gal/</link><description>Novas da Xunta - C. do Medio Rural</description><language>gl</language><item><title>'.$title.'</title><link>'.self::NOTICE.'</link><guid>'.self::NOTICE.'</guid><pubDate>Wed, 30 Dec 2026 15:31:32 +0100</pubDate></item></channel></rss>';
    }
}
