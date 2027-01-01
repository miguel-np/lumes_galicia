<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\OfficialNoticeClock;
use App\Service\OfficialData\XuntaArchivedMultiNoticeContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XuntaArchivedMultiNoticeContractTest extends TestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/parte-ficticio';
    private const TITLE = 'Medio rural informa da situación dos lumes forestais con datos recollidos ata as 20,30 h. de hoxe';
    private const INTRO = 'A Consellería do Medio Rural informa da situación dos incendios forestais rexistrados en Galicia con datos recollidos ata as 20,30 horas de hoxe.';
    private const SECTIONS = '<h2>PONTEVEDRA</h2><p><strong>Controlado Concello Ficticio-Parroquia A</strong></p><p>Texto ficticio do primeiro parte.</p><p><strong>Estabilizado Concello Ficticio-Parroquia B</strong></p><p>Texto ficticio do segundo parte.</p><h2>OURENSE</h2><p><strong>Extinguido Lugar Ficticio</strong></p><p>Texto ficticio do terceiro parte.</p>';

    public function testSeparatesReviewSectionsWithoutInventingIncidentIdentityOrCurrentStatus(): void
    {
        $raw = self::article();
        $result = self::contract()->decode($raw, self::URL, self::now());

        self::assertSame([
            'notice_id' => '012345',
            'source_url' => self::URL,
            'sha256' => hash('sha256', $raw),
            'retrieved_at' => '2027-01-01T19:00:00+00:00',
            'published_date' => '2026-08-10',
            'updated_date' => '2026-08-10',
            'reported_cutoff_at' => '2026-08-10T18:30:00+00:00',
            'evidence_type' => 'historical_multi_notice_review',
            'section_count' => 3,
            'sections' => [
                ['ordinal' => 1, 'province_label' => 'Pontevedra', 'heading_status' => 'controlled', 'heading_location_label' => 'Concello Ficticio-Parroquia A', 'body_sha256' => hash('sha256', 'Texto ficticio do primeiro parte.'), 'review_required' => true],
                ['ordinal' => 2, 'province_label' => 'Pontevedra', 'heading_status' => 'stabilized', 'heading_location_label' => 'Concello Ficticio-Parroquia B', 'body_sha256' => hash('sha256', 'Texto ficticio do segundo parte.'), 'review_required' => true],
                ['ordinal' => 3, 'province_label' => 'Ourense', 'heading_status' => 'extinguished', 'heading_location_label' => 'Lugar Ficticio', 'body_sha256' => hash('sha256', 'Texto ficticio do terceiro parte.'), 'review_required' => true],
            ],
        ], $result);
        self::assertStringNotContainsString('Texto ficticio', json_encode($result, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('invalid')]
    public function testMissingOrAmbiguousStructureRequiresReview(string $raw): void
    {
        $this->expectException(\UnexpectedValueException::class);
        self::contract()->decode($raw, self::URL, self::now());
    }

    /** @return iterable<string,array{string}> */
    public static function invalid(): iterable
    {
        yield 'department absent' => [str_replace('Departamentos/Medio_Rural/', 'Departamentos/Sanidade/', self::article())];
        yield 'canonical mismatch' => [str_replace('012345', '012346', self::article())];
        yield 'conflicting publication date' => [str_replace('10 de agosto', '9 de agosto', self::article())];
        yield 'disagreeing cutoff' => [self::article(intro: str_replace('20,30', '19,30', self::INTRO))];
        yield 'invalid cutoff' => [self::article(title: str_replace('20,30', '25,30', self::TITLE), intro: str_replace('20,30', '25,30', self::INTRO))];
        yield 'no province' => [self::article(sections: str_replace('<h2>PONTEVEDRA</h2>', '', self::SECTIONS))];
        yield 'unknown province' => [self::article(sections: str_replace('PONTEVEDRA', 'FICTICIA', self::SECTIONS))];
        yield 'missing body' => [self::article(sections: str_replace('<p>Texto ficticio do primeiro parte.</p>', '', self::SECTIONS))];
        yield 'duplicate label in province' => [self::article(sections: str_replace('Parroquia B', 'Parroquia A', self::SECTIONS))];
        yield 'unknown status' => [self::article(sections: str_replace('Estabilizado', 'Descoñecido', self::SECTIONS))];
        yield 'heading without strong' => [self::article(sections: str_replace('<strong>Estabilizado Concello Ficticio-Parroquia B</strong>', 'Estabilizado Concello Ficticio-Parroquia B', self::SECTIONS))];
        yield 'unsectioned content' => [self::article(sections: '<p>Texto sen entidade.</p>'.self::SECTIONS)];
        yield 'province without section' => [self::article(sections: '<h2>LUGO</h2>'.self::SECTIONS)];
        yield 'trailing empty province' => [self::article(sections: self::SECTIONS.'<h2>A CORUÑA</h2>')];
        yield 'empty report' => [self::article(sections: '')];
    }

    private static function contract(): XuntaArchivedMultiNoticeContract
    {
        return new XuntaArchivedMultiNoticeContract(new OfficialNoticeClock());
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2027-01-01T19:00:00Z');
    }

    private static function article(string $title = self::TITLE, string $intro = self::INTRO, string $sections = self::SECTIONS): string
    {
        $canonical = str_replace('/gl/', '/', self::URL).'?langId=gl_ES';

        return '<!DOCTYPE html><html><head><meta property="og:url" content="'.$canonical.'"><meta property="og:site_name" content="Xunta de Galicia"></head><body><div id="audioContido"><h2 class="contedor__ext__titulo">'.$title.'</h2><div id="dataOculta">2026-08-10</div><div class="contedor__ext__corpo"><p><strong>Santiago de Compostela, 10 de agosto de 2026</strong></p><p>'.$intro.'</p>'.$sections.'<p><em> </em></p></div><div class="contedor__ext__etiquetas"><a href="https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/">Medio Rural</a></div><div class="contedor__ext__ultima__modificacion"><div>Data de actualización: <span>10/08/2026</span></div></div></div></body></html>';
    }
}
