<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\ReadXuntaArchivedEvidenceReviewCommand;
use App\Repository\XuntaArchivedEvidenceReviewView;
use App\Repository\XuntaArchivedEvidenceStore;
use App\Service\OfficialData\OfficialNoticeClock;
use App\Service\OfficialData\XuntaArchivedMultiNoticeContract;
use App\Service\OfficialData\XuntaArchivedNoticeContract;
use App\Service\OfficialData\XuntaLocalSandboxGuard;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

final class XuntaArchivedEvidenceReviewTest extends IsolatedWebTestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testSameSemanticRevisionWithTwoRawHashesIsAvailableForReview(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $raw = self::article();
        $other = str_replace('</head>', '<!-- shell variation --></head>', $raw);
        $store = self::store();
        $first = $store->recordSingle($raw, self::URL, $at);
        $store->recordSingle($other, self::URL, $at);
        $view = self::view()->view('012345', $at);

        self::assertSame('available_for_review', $view['status']);
        self::assertSame($first['semantic_sha256'], $view['semantic_sha256']);
        $hashes = [hash('sha256', $raw), hash('sha256', $other)];
        sort($hashes);
        self::assertSame($hashes, $view['raw_sha256']);
        self::assertIsArray($view['evidence']);
        self::assertArrayHasKey('reported_status', $view['evidence']);
        self::assertSame('extinguished', $view['evidence']['reported_status']);
        self::assertArrayHasKey('reported_area', $view['evidence']);
        self::assertSame('25.47', $view['evidence']['reported_area']['amount']);
        self::assertSame('unresolved', $view['evidence']['incident_identity_status']);
        self::assertSame('not_established', $view['evidence']['current_incident_status']);
        self::assertArrayNotHasKey('incident_id', $view['evidence']);
        self::assertArrayNotHasKey('raw_document', $view['evidence']);
    }

    public function testLaterRevisionIsSelectedButEarlierDocumentEvidenceRemains(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store = self::store();
        $store->recordSingle(self::article(), self::URL, $at);
        $later = $store->recordSingle(str_replace('25,47', '26,47', self::article()), self::URL, $at->modify('+1 minute'));

        $view = self::view()->view('012345', $at->modify('+2 minutes'));
        self::assertSame('available_for_review', $view['status']);
        self::assertSame($later['semantic_sha256'], $view['semantic_sha256']);
        self::assertIsArray($view['evidence']);
        self::assertArrayHasKey('reported_area', $view['evidence']);
        self::assertSame('26.47', $view['evidence']['reported_area']['amount']);
        self::assertSame(2, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_archived_evidence'));
    }

    public function testConflictingSimultaneousSemanticRevisionsRequireReview(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store = self::store();
        $store->recordSingle(self::article(), self::URL, $at);
        $store->recordSingle(str_replace('25,47', '26,47', self::article()), self::URL, $at);
        $view = self::view()->view('012345', $at);

        self::assertSame('revision_conflict', $view['status']);
        self::assertSame('2027-01-01T10:00:00+00:00', $view['retrieved_at']);
        self::assertNull($view['evidence']);
        self::assertNull($view['semantic_sha256']);
    }

    public function testUnavailableOrTamperedEvidenceDoesNotBecomeAReportedObservation(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        self::assertSame('not_imported', self::view()->view('012345', $at)['status']);
        self::store()->recordSingle(self::article(), self::URL, $at);
        self::assertSame('unavailable', self::view()->view('012345', $at->modify('-1 minute'))['status']);
        static::entityManager()->getConnection()->executeStatement("UPDATE xunta_archived_evidence SET payload = jsonb_set(payload, '{reported_area,amount}', to_jsonb('999'::text))");
        $view = self::view()->view('012345', $at);
        self::assertSame('unavailable', $view['status']);
        self::assertNull($view['evidence']);
        self::expectException(\InvalidArgumentException::class);
        self::view()->view('invalid', $at);
    }

    public function testLocalReviewCommandIsReadOnlyAndRejectsProduction(): void
    {
        static::createClient();
        $clock = new MockClock('2027-01-01T10:00:00Z');
        self::store()->recordSingle(self::article(), self::URL, $clock->now());
        $command = new CommandTester(new ReadXuntaArchivedEvidenceReviewCommand(self::view(), new XuntaLocalSandboxGuard(static::entityManager()->getConnection(), 'test'), $clock));
        self::assertSame(0, $command->execute(['notice-id' => '012345']));
        $result = json_decode($command->getDisplay(), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame('available_for_review', $result['status']);
        self::assertSame('unresolved', $result['evidence']['incident_identity_status']);
        self::assertSame('not_established', $result['evidence']['current_incident_status']);
        self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM xunta_archived_retrievals'));

        $denied = new CommandTester(new ReadXuntaArchivedEvidenceReviewCommand(self::view(), new XuntaLocalSandboxGuard(static::entityManager()->getConnection(), 'prod'), $clock));
        self::assertSame(1, $denied->execute(['notice-id' => '012345']));
    }

    private static function view(): XuntaArchivedEvidenceReviewView
    {
        return new XuntaArchivedEvidenceReviewView(static::entityManager()->getConnection());
    }

    private static function store(): XuntaArchivedEvidenceStore
    {
        $clock = new OfficialNoticeClock();

        return new XuntaArchivedEvidenceStore(static::entityManager()->getConnection(), new XuntaArchivedNoticeContract($clock), new XuntaArchivedMultiNoticeContract($clock), 'test');
    }

    private static function article(): string
    {
        return '<!DOCTYPE html><html><head><meta property="og:url" content="https://www.xunta.gal/notas-de-prensa/-/nova/012345/aviso-ficticio?langId=gl_ES"><meta property="og:site_name" content="Xunta de Galicia"></head><body><div id="audioContido"><h2 class="contedor__ext__titulo">Extinguido o incendio forestal do concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia</h2><div id="dataOculta">2026-10-19</div><div class="contedor__ext__corpo"><p>Santiago de Compostela, 19 de outubro de 2026</p><p>A Consellería do Medio Rural informa que o incendio rexistrado no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.</p><p>Este lume finalmente afectou unha superficie de 25,47 hectáreas.</p></div><div class="contedor__ext__etiquetas"><a href="https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/">Medio Rural</a></div><div class="contedor__ext__ultima__modificacion"><div>Data de actualización: <span>19/10/2026</span></div></div></div></body></html>';
    }
}
