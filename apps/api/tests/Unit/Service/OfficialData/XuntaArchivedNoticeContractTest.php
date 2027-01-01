<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\OfficialNoticeClock;
use App\Service\OfficialData\XuntaArchivedNoticeContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XuntaArchivedNoticeContractTest extends TestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';
    private const TITLE = 'Extinguido o incendio forestal do concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia';
    private const BODY = 'A Consellería do Medio Rural informa que o incendio rexistrado no concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia, quedou extinguido ás 13,10 horas de hoxe.';
    private const AREA = 'Este lume iniciouse ás 08,00 horas e finalmente afectou unha superficie de 25,47 hectáreas, das cales 10 son de monte raso.';

    public function testExtractsOnlyExplicitHistoricalFactsWithProvenance(): void
    {
        $raw = self::article();
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame([
            'notice_id' => '012345',
            'source_url' => self::URL,
            'sha256' => hash('sha256', $raw),
            'retrieved_at' => '2027-01-01T19:00:00+00:00',
            'published_date' => '2026-10-19',
            'updated_date' => '2026-10-19',
            'reported_status' => 'extinguished',
            'municipality' => 'Concello Ficticio',
            'province' => 'A Coruña',
            'parish' => 'da Parroquia Ficticia',
            'reported_area' => ['amount' => '25.47', 'unit' => 'ha', 'qualification' => 'final'],
            'reported_status_since' => '2026-10-19T11:10:00+00:00',
            'reported_ignition_at' => null,
            'evidence_type' => 'historical_official_notice',
        ], $result);
    }

    public function testPreviousDayIsNotPublicationDay(): void
    {
        $raw = self::article(body: str_replace('ás 13,10 horas de hoxe', 'onte ás 22,44 horas', self::BODY));
        $result = self::contract()->decode($raw, self::URL, self::now());
        self::assertSame('2026-10-18T20:44:00+00:00', $result['reported_status_since']);
    }

    public function testConatoPreservesSquareMetresAndDoesNotInventDate(): void
    {
        $raw = self::article(
            title: 'Extinguido un conato de incendio forestal no concello ourensán de Concello Ficticio, parroquia de Parroquia Ficticia, que afectou unha zona ficticia',
            body: 'A Consellería do Medio Rural informa dun conato de incendio forestal, xa extinguido, que se rexistrou no concello ourensán de Concello Ficticio, parroquia de Parroquia Ficticia, e que afectou 100 metros cadrados dentro dunha zona ficticia.',
            area: 'O conato iniciouse ás 18,44 horas e quedou extinguido ás 20,22 h.',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());
        self::assertSame('Ourense', $result['province']);
        self::assertSame(['amount' => '100', 'unit' => 'm2', 'qualification' => 'reported'], $result['reported_area']);
        self::assertNull($result['reported_status_since']);
    }

    public function testHistoricalActiveReportPreservesLowerBoundAndNoCurrentClaim(): void
    {
        $raw = self::article(
            title: 'Activo un incendio forestal no concello pontevedrés de Concello Ficticio, parroquia de Parroquia Ficticia',
            body: 'A Consellería do Medio Rural informa de que permanece activo desde as 05,58 horas de hoxe un incendio forestal no concello pontevedrés de Concello Ficticio, parroquia de Parroquia Ficticia. Segundo as últimas estimacións provisionais, este lume supera as 20 hectáreas.',
            area: ' ',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame('active', $result['reported_status']);
        self::assertSame(['amount' => '20', 'unit' => 'ha', 'qualification' => 'lower_bound'], $result['reported_area']);
        self::assertSame('2026-10-19T03:58:00+00:00', $result['reported_status_since']);
        self::assertArrayNotHasKey('current_status', $result);
    }

    #[DataProvider('activeArestoraSuffixes')]
    public function testActiveArestoraDoesNotConfuseIgnitionWithStatusOnset(string $suffix): void
    {
        $raw = self::article(
            title: 'Activo un incendio forestal no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia',
            body: 'A Consellería do Medio Rural informa dun incendio forestal, activo arestora, que se rexistra no concello lucense de Concello Ficticio, parroquia de Parroquia Ficticia. O lume iniciouse ás 17,02 horas de hoxe e segundo as últimas estimacións provisionais supera as 20 hectáreas.'.$suffix,
            area: ' ',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame('active', $result['reported_status']);
        self::assertNull($result['reported_status_since']);
        self::assertSame('2026-10-19T15:02:00+00:00', $result['reported_ignition_at']);
        self::assertSame(['amount' => '20', 'unit' => 'ha', 'qualification' => 'lower_bound'], $result['reported_area']);
    }

    /** @return iterable<array{string}> */
    public static function activeArestoraSuffixes(): iterable
    {
        yield [''];
        yield [' Para a súa extinción mobilizáronse polo de agora recursos de proba.'];
    }

    #[DataProvider('activeAreaSuffixes')]
    public function testExplicitActiveOnsetWithSeparateSmallProvisionalArea(string $suffix): void
    {
        $raw = self::article(
            title: 'Activo un incendio forestal no concello ourensán de Concello Ficticio, parroquia de Parroquia Ficticia, que afecta ao parque ficticio',
            body: 'A Consellería do Medio Rural informa que está activo, desde as 21,10 horas de hoxe, un incendio forestal rexistrado no concello ourensán de Concello Ficticio, parroquia de Parroquia Ficticia, dentro do Parque Natural Ficticio',
            area: 'Segundo as últimas estimacións provisionais, este lume afecta unha superficie de 0,2 hectáreas.'.$suffix,
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame('active', $result['reported_status']);
        self::assertSame('2026-10-19T19:10:00+00:00', $result['reported_status_since']);
        self::assertNull($result['reported_ignition_at']);
        self::assertSame(['amount' => '0.2', 'unit' => 'ha', 'qualification' => 'provisional_estimate'], $result['reported_area']);
    }

    /** @return iterable<array{string}> */
    public static function activeAreaSuffixes(): iterable
    {
        yield [''];
        yield [' Para a súa extinción mobilizáronse recursos de proba.'];
    }

    public function testHistoricalStabilizedReportPreservesApproximateEstimate(): void
    {
        $raw = self::article(
            title: 'Estabilizado un incendio forestal no concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia',
            body: 'A Consellería do Medio Rural informa que un incendio rexistrado no concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia, quedou estabilizado ás 08,29 horas de hoxe.',
            area: 'Este lume iniciouse ás 22,19 horas de onte e, segundo as últimas estimacións provisionais, afecta unha superficie de arredor das 20 hectáreas.',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame('stabilized', $result['reported_status']);
        self::assertSame(['amount' => '20', 'unit' => 'ha', 'qualification' => 'approximate_estimate'], $result['reported_area']);
        self::assertSame('2026-10-19T06:29:00+00:00', $result['reported_status_since']);
        self::assertSame('2026-10-18T20:19:00+00:00', $result['reported_ignition_at']);
    }

    public function testHistoricalControlledReportPreservesProvisionalEstimate(): void
    {
        $raw = self::article(
            title: str_replace('Extinguido', 'Controlado', self::TITLE),
            body: str_replace('extinguido', 'controlado', self::BODY),
            area: 'Este lume iniciouse ás 22,19 horas de onte e, segundo as últimas estimacións provisionais, afecta unha superficie de 25 hectáreas.',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame('controlled', $result['reported_status']);
        self::assertSame(['amount' => '25', 'unit' => 'ha', 'qualification' => 'provisional_estimate'], $result['reported_area']);
        self::assertSame('2026-10-19T11:10:00+00:00', $result['reported_status_since']);
    }

    public function testOfficialControlledVariantUsesDeclaredEstimateRatherThanInferredFinalArea(): void
    {
        $raw = self::article(
            title: str_replace('Extinguido', 'Controlado', self::TITLE),
            body: 'A Consellería do Medio Rural informa de que o incendio forestal do concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia, quedou controlado ás 10,25 horas de hoxe.',
            area: 'O lume iniciouse ás 17,02 horas do martes e segundo as últimas estimacións provisionais afecta unha superficie de 71,98 hectáreas.',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame(['amount' => '71.98', 'unit' => 'ha', 'qualification' => 'provisional_estimate'], $result['reported_area']);
        self::assertSame('2026-10-19T08:25:00+00:00', $result['reported_status_since']);
    }

    public function testControlledSinceAndAreaLowerBoundRemainExplicit(): void
    {
        $raw = self::article(
            title: str_replace('Extinguido', 'Controlado', self::TITLE),
            body: 'A Consellería do Medio Rural informa que o incendio forestal rexistrado no concello coruñés de Concello Ficticio, parroquia da Parroquia Ficticia, está controlado desde as 17,04 horas de hoxe.',
            area: 'O lume iniciouse ás 01,15 horas de hoxe e segundo as últimas estimacións provisionais supera as 20 hectáreas.',
        );
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame(['amount' => '20', 'unit' => 'ha', 'qualification' => 'lower_bound'], $result['reported_area']);
        self::assertSame('2026-10-19T15:04:00+00:00', $result['reported_status_since']);
    }

    #[DataProvider('invalidArticles')]
    public function testRejectsUnrecognizedOrContradictoryEvidence(string $raw, string $url = self::URL): void
    {
        $this->expectException(\UnexpectedValueException::class);
        self::contract()->decode($raw, $url, self::now());
    }

    /** @return iterable<string,array{0:string,1?:string}> */
    public static function invalidArticles(): iterable
    {
        yield 'nonofficial URL' => [self::article(), 'https://example.com/012345'];
        yield 'canonical mismatch' => [str_replace('012345', '012346', self::article())];
        yield 'not Medio Rural' => [str_replace('Departamentos/Medio_Rural/', 'Departamentos/Sanidade/', self::article())];
        yield 'wrong date' => [str_replace('19 de outubro', '20 de outubro', self::article())];
        yield 'future date' => [str_replace(['2026-10-19', '19/10/2026', '19 de outubro de 2026'], ['2027-01-03', '03/01/2027', '3 de xaneiro de 2027'], self::article())];
        yield 'status conflict' => [self::article(title: str_replace('Extinguido', 'Activo', self::TITLE))];
        yield 'location conflict' => [self::article(body: str_replace('Concello Ficticio', 'Concello Diferente', self::BODY))];
        yield 'missing official statement' => [self::article(body: str_replace('A Consellería do Medio Rural', 'Un usuario', self::BODY))];
        yield 'conflicting final areas' => [self::article(area: 'Este lume finalmente afectou unha superficie de 25 hectáreas; finalmente afectou unha superficie de 30 hectáreas.')];
        yield 'conflicting provisional areas' => [self::article(title: str_replace('Extinguido', 'Controlado', self::TITLE), body: str_replace('extinguido', 'controlado', self::BODY), area: 'O lume, segundo as últimas estimacións provisionais, afecta unha superficie de 25 hectáreas; segundo as últimas estimacións provisionais, supera as 30 hectáreas.')];
        yield 'missing final area' => [self::article(area: 'A superficie non foi determinada.')];
        yield 'source date contradiction' => [str_replace('19 de outubro', '18 de outubro', self::article(title: str_replace('Extinguido', 'Controlado', self::TITLE), body: str_replace('extinguido', 'controlado', self::BODY)))];
        yield 'revision ambiguity' => [str_replace('19/10/2026', '20/10/2026', self::article())];
        yield 'ignition after extinguishing' => [self::article(area: 'Este lume iniciouse ás 18,00 horas de hoxe e finalmente afectou unha superficie de 25 hectáreas.')];
        yield 'ambiguous event time' => [self::article(body: str_replace('13,10', '28,45', self::BODY))];
    }

    private static function contract(): XuntaArchivedNoticeContract
    {
        return new XuntaArchivedNoticeContract(new OfficialNoticeClock());
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2027-01-01T19:00:00Z');
    }

    private static function article(string $title = self::TITLE, string $body = self::BODY, string $area = self::AREA): string
    {
        $canonical = str_replace('/gl/', '/', self::URL).'?langId=gl_ES';

        return '<!DOCTYPE html><html><head><meta property="og:url" content="'.$canonical.'"><meta property="og:site_name" content="Xunta de Galicia"></head><body><div id="audioContido"><h2 class="contedor__ext__titulo">'.$title.'</h2><div id="dataOculta">2026-10-19</div><div class="contedor__ext__corpo"><p>Santiago de Compostela, 19 de outubro de 2026</p><p>'.$body.'</p><p>'.$area.'</p></div><div class="contedor__ext__etiquetas"><a href="https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/">Medio Rural</a></div><div class="contedor__ext__ultima__modificacion"><div><div>Data de actualización: <span>19/10/2026</span></div></div></div></div></body></html>';
    }
}
