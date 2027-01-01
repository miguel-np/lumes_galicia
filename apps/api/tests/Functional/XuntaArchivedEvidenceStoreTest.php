<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Command\IngestXuntaArchivedEvidenceCommand;
use App\Repository\XuntaArchivedEvidenceStore;
use App\Service\OfficialData\OfficialNoticeClock;
use App\Service\OfficialData\XuntaArchivedMultiNoticeContract;
use App\Service\OfficialData\XuntaArchivedNoticeContract;
use App\Service\OfficialData\XuntaArchivedNoticeReader;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class XuntaArchivedEvidenceStoreTest extends IsolatedWebTestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testChangingRawHtmlDoesNotDuplicateEquivalentDocumentEvidence(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $raw = self::article();
        $other = str_replace('</head>', '<!-- shell variation --></head>', $raw);
        $store = self::store();
        $first = $store->recordSingle($raw, self::URL, $at);
        $second = $store->recordSingle($other, self::URL, $at->modify('+1 minute'));
        self::assertFalse($store->recordSingle($raw, self::URL, $at)['inserted']);

        self::assertTrue($first['inserted']);
        self::assertFalse($second['inserted']);
        self::assertSame($first['semantic_sha256'], $second['semantic_sha256']);
        $db = static::entityManager()->getConnection();
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_evidence'));
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_retrievals'));
        self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(DISTINCT raw_sha256) FROM xunta_archived_retrievals'));
        $row = $db->fetchAssociative('SELECT * FROM xunta_archived_evidence');
        self::assertIsArray($row);
        self::assertArrayNotHasKey('raw_document', $row);
        self::assertStringNotContainsString('shell variation', (string) $row['payload']);
        $payload = json_decode((string) $row['payload'], true, 16, JSON_THROW_ON_ERROR);
        self::assertSame('historical_official_notice', $payload['evidence_type']);
        self::assertSame('unresolved', $payload['incident_identity_status']);
        self::assertSame('not_established', $payload['current_incident_status']);
        self::assertArrayNotHasKey('incident_id', $payload);
        self::assertArrayNotHasKey('retrieved_at', $payload);
        self::assertArrayNotHasKey('sha256', $payload);
    }

    public function testDocumentRevisionAndDifferentNoticeStaySeparateWithoutHeuristicMerge(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store = self::store();
        $first = $store->recordSingle(self::article(), self::URL, $at);
        $revision = $store->recordSingle(str_replace('25,47', '26,47', self::article()), self::URL, $at->modify('+1 minute'));
        $otherUrl = str_replace('012345', '012346', self::URL);
        $other = $store->recordSingle(str_replace('012345', '012346', self::article()), $otherUrl, $at->modify('+2 minutes'));

        self::assertTrue($revision['inserted']);
        self::assertTrue($other['inserted']);
        self::assertNotSame($first['semantic_sha256'], $revision['semantic_sha256']);
        self::assertNotSame($first['semantic_sha256'], $other['semantic_sha256']);
        $db = static::entityManager()->getConnection();
        self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_evidence'));
        self::assertSame(2, (int) $db->fetchOne("SELECT COUNT(*) FROM xunta_archived_evidence WHERE notice_id = '012345'"));
        self::assertSame(1, (int) $db->fetchOne("SELECT COUNT(*) FROM xunta_archived_evidence WHERE notice_id = '012346'"));
    }

    public function testMultiBulletinIsReviewOnlyAndDoesNotPersistRawBodies(): void
    {
        static::createClient();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store = self::store();
        $result = $store->recordMulti(self::multiArticle(), self::URL, $at);

        self::assertTrue($result['inserted']);
        $db = static::entityManager()->getConnection();
        $payload = json_decode((string) $db->fetchOne('SELECT payload::text FROM xunta_archived_evidence'), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame('historical_multi_notice_review', $payload['evidence_type']);
        self::assertSame(2, $payload['section_count']);
        self::assertTrue($payload['sections'][0]['review_required']);
        self::assertTrue($payload['sections'][1]['review_required']);
        self::assertSame('unresolved', $payload['incident_identity_status']);
        self::assertStringNotContainsString('Texto arbitrario', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testMalformedOrContradictorySourcePreservesEarlierEvidence(): void
    {
        static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store->recordSingle(self::article(), self::URL, $at);

        try {
            $store->recordSingle(str_replace('19 de outubro', '18 de outubro', self::article()), self::URL, $at->modify('+1 minute'));
            self::fail('Conflicting date accepted.');
        } catch (\UnexpectedValueException) {
            $db = static::entityManager()->getConnection();
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_evidence'));
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_retrievals'));
        }
    }

    public function testDatabaseRejectsNullIdentityAndStatusClaims(): void
    {
        static::createClient();
        self::store()->recordSingle(self::article(), self::URL, new \DateTimeImmutable('2027-01-01T10:00:00Z'));
        $this->expectException(DriverException::class);
        static::entityManager()->getConnection()->executeStatement("UPDATE xunta_archived_evidence SET payload = jsonb_set(payload, '{incident_identity_status}', 'null'::jsonb)");
    }

    public function testStoredSemanticConflictDoesNotRewriteOrAddRetrieval(): void
    {
        static::createClient();
        $store = self::store();
        $at = new \DateTimeImmutable('2027-01-01T10:00:00Z');
        $store->recordSingle(self::article(), self::URL, $at);
        $db = static::entityManager()->getConnection();
        $db->executeStatement("UPDATE xunta_archived_evidence SET payload = payload || '{\"tampered\":true}'::jsonb");

        try {
            $store->recordSingle(self::article(), self::URL, $at->modify('+1 minute'));
            self::fail('Conflicting semantic record accepted.');
        } catch (\UnexpectedValueException) {
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM xunta_archived_retrievals'));
            self::assertStringContainsString('tampered', (string) $db->fetchOne('SELECT payload::text FROM xunta_archived_evidence'));
        }
    }

    public function testLocalCommandChecksSandboxBeforeNetworkAndEmitsOnlyEvidenceMetadata(): void
    {
        static::createClient();
        $http = new MockHttpClient(new MockResponse(self::article(), ['http_code' => 200, 'response_headers' => ['Content-Type: text/html; charset=UTF-8']]));
        $clock = new MockClock('2027-01-01T10:00:00Z');
        $reader = new XuntaArchivedNoticeReader($http, new XuntaArchivedNoticeContract(new OfficialNoticeClock()), 'test', $clock);
        $denied = new CommandTester(new IngestXuntaArchivedEvidenceCommand($reader, self::store('prod')));
        self::assertSame(1, $denied->execute(['url' => self::URL]));
        self::assertSame(0, $http->getRequestsCount());

        $command = new CommandTester(new IngestXuntaArchivedEvidenceCommand($reader, self::store()));
        self::assertSame(0, $command->execute(['url' => self::URL]));
        $result = json_decode($command->getDisplay(), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame('stored', $result['status']);
        self::assertSame('unresolved', $result['incident_identity_status']);
        self::assertSame('not_established', $result['current_incident_status']);
        self::assertArrayNotHasKey('raw', $result);
        self::assertSame(1, $http->getRequestsCount());
    }

    private static function store(string $environment = 'test'): XuntaArchivedEvidenceStore
    {
        $clock = new OfficialNoticeClock();

        return new XuntaArchivedEvidenceStore(static::entityManager()->getConnection(), new XuntaArchivedNoticeContract($clock), new XuntaArchivedMultiNoticeContract($clock), $environment);
    }

    private static function article(): string
    {
        return '<!DOCTYPE html><html><head><meta property="og:url" content="https://www.xunta.gal/notas-de-prensa/-/nova/012345/aviso-ficticio?langId=gl_ES"><meta property="og:site_name" content="Xunta de Galicia"></head><body><div id="audioContido"><h2 class="contedor__ext__titulo">Extinguido o incendio forestal do concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia</h2><div id="dataOculta">2026-10-19</div><div class="contedor__ext__corpo"><p>Santiago de Compostela, 19 de outubro de 2026</p><p>A Consellería do Medio Rural informa que o incendio rexistrado no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.</p><p>Este lume finalmente afectou unha superficie de 25,47 hectáreas.</p></div><div class="contedor__ext__etiquetas"><a href="https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/">Medio Rural</a></div><div class="contedor__ext__ultima__modificacion"><div>Data de actualización: <span>19/10/2026</span></div></div></div></body></html>';
    }

    private static function multiArticle(): string
    {
        return str_replace(
            ['Extinguido o incendio forestal do concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia', '<p>A Consellería do Medio Rural informa que o incendio rexistrado no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.</p><p>Este lume finalmente afectou unha superficie de 25,47 hectáreas.</p>'],
            ['Medio rural informa da situación dos lumes forestais con datos recollidos ata as 20,30 h. de hoxe', '<p>A Consellería do Medio Rural informa da situación dos incendios forestais rexistrados en Galicia con datos recollidos ata as 20,30 horas de hoxe.</p><h2>LUGO</h2><p><strong>Extinguido Concello Ficticio A</strong></p><p>Texto arbitrario para revisión.</p><p><strong>Controlado Concello Ficticio B</strong></p><p>Texto arbitrario alternativo.</p>'],
            self::article(),
        );
    }
}
