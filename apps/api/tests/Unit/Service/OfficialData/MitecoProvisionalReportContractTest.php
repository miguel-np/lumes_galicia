<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\MitecoProvisionalReportContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MitecoProvisionalReportContractTest extends TestCase
{
    public function testSeparatesOfficialAdvanceCutoffFromProvisionalEstimateAndUnknownGrassArea(): void
    {
        $raw = self::document();
        $result = json_decode(json_encode((new MitecoProvisionalReportContract())->decode($raw, self::retrievedAt()), JSON_THROW_ON_ERROR), true, 16, JSON_THROW_ON_ERROR);

        self::assertSame('provisional_mixed_ccaa_effis', $result['coverage']);
        self::assertSame('not_established', $result['current_incident_status']);
        self::assertSame('2025-01-01', $result['period_start']);
        self::assertSame('2025-12-27', $result['period_end']);
        self::assertSame('2025-11-30', $result['ccaa_advance_through']);
        self::assertSame('2025-12-27', $result['generated_date']);
        self::assertSame('27/12/2025, 13:32:03', $result['generated_at_source']);
        self::assertSame('GALICIA', $result['territory']);
        self::assertSame(33, $result['reported_sinistros']);
        self::assertSame(22, $result['reported_conatos']);
        self::assertSame(11, $result['reported_incendios']);
        self::assertSame('122.45', $result['reported_forest_ha']);
        self::assertSame('100.10', $result['reported_wooded_ha']);
        self::assertSame('22.35', $result['reported_non_wooded_ha']);
        self::assertNull($result['reported_herbaceous_ha']);
        self::assertSame('undifferentiated_non_wooded', $result['non_wooded_breakdown']);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertArrayNotHasKey('coordinates', $result);
        self::assertArrayNotHasKey('incident_count', $result);
    }

    public function testDifferentiatedGrassIsReportedOnlyWhenSourceDistinguishesIt(): void
    {
        $data = self::data();
        $data['sinHerb'] = [];
        $data['ccaa'][0]['tNoArb'] = 12.35;
        $data['ccaa'][0]['tHerb'] = 10;
        $result = (new MitecoProvisionalReportContract())->decode(self::document($data), self::retrievedAt());

        self::assertSame('22.35', $result['reported_non_wooded_ha']);
        self::assertSame('10.00', $result['reported_herbaceous_ha']);
        self::assertSame('differentiated', $result['non_wooded_breakdown']);
    }

    #[DataProvider('invalidData')]
    public function testInvalidSourceDataFailsClosed(string $case): void
    {
        $data = self::data();
        switch ($case) {
            case 'duplicate':
                $data['ccaa'][] = $data['ccaa'][0];
                break;
            case 'missing':
                $data['ccaa'][0]['name'] = 'OTHER';
                break;
            case 'count':
                $data['ccaa'][0]['n'] = 34;
                break;
            case 'negative':
                $data['ccaa'][0]['nC'] = -1;
                break;
            case 'area':
                $data['ccaa'][0]['tFor'] = 122.46;
                break;
            case 'precision':
                $data['ccaa'][0]['tFor'] = 122.451;
                break;
            case 'string':
                $data['ccaa'][0]['tFor'] = '122.45';
                break;
            case 'unknown-area-conflict':
                $data['ccaa'][0]['tHerb'] = 10;
                break;
            case 'missing-flag':
                unset($data['sinHerb']);
                break;
            case 'future':
                $data['meta']['d1'] = '2026-01-02';
                break;
            case 'cutoff':
                $data['meta']['fechaAvance'] = '2025-12-28';
                break;
            case 'invalid-date':
                $data['meta']['fechaAvance'] = '2025-11-31';
                break;
            case 'generation':
                $data['meta']['gen'] = '28/12/2025, 13:32:03';
                break;
            case 'country':
                $data['meta']['ambito'] = 'OTHER';
                break;
        }
        $this->expectException(\UnexpectedValueException::class);
        (new MitecoProvisionalReportContract())->decode(self::document($data), self::retrievedAt());
    }

    /** @return iterable<array{string}> */
    public static function invalidData(): iterable
    {
        foreach (['duplicate', 'missing', 'count', 'negative', 'area', 'precision', 'string', 'unknown-area-conflict', 'missing-flag', 'future', 'cutoff', 'invalid-date', 'generation', 'country'] as $case) {
            yield [$case];
        }
    }

    public function testVisibleMethodologyMustCorroborateTheAdvanceCutoff(): void
    {
        $raw = str_replace('30/11/2025', '29/11/2025', self::document());
        $this->expectException(\UnexpectedValueException::class);
        (new MitecoProvisionalReportContract())->decode($raw, self::retrievedAt());
    }

    public function testVisibleUnknownAreaFlagMustAgreeWithData(): void
    {
        $raw = str_replace('GALICIA y', 'ARAGÓN y', self::document());
        $this->expectException(\UnexpectedValueException::class);
        (new MitecoProvisionalReportContract())->decode($raw, self::retrievedAt());
    }

    #[DataProvider('invalidDocuments')]
    public function testRefusesUnknownDocumentShapeOrExecutableData(string $raw): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new MitecoProvisionalReportContract())->decode($raw, self::retrievedAt());
    }

    /** @return iterable<array{string}> */
    public static function invalidDocuments(): iterable
    {
        yield ['<html><title>unavailable</title></html>'];
        yield [str_replace('var D=', 'var D=Object.assign(', self::document())];
        yield [str_replace('Informe MITECO-CCAA-EFFIS 2025', 'Informe MITECO-CCAA-EFFIS 2024', self::document())];
        yield [str_replace('</script>', '</script><script>var D={};'."\n".'</script>', self::document())];
        yield [str_repeat('x', 4194305)];
        yield [self::document()."\xff"];
    }

    public static function retrievedAt(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-01-01T10:00:00Z');
    }

    /** @return array{meta:array<string,string>,ccaa:list<array<string,int|float|string>>,sinHerb:list<string>} */
    public static function data(): array
    {
        return [
            'meta' => [
                'ambito' => 'ESPAÑA', 'curYear' => '2025', 'd0' => '2025-01-01', 'd1' => '2025-12-27', 'fechaAvance' => '2025-11-30',
                'fechaGen' => '2025-12-27', 'src' => 'synthetic.xlsx', 'gen' => '27/12/2025, 13:32:03', 'ver' => '5.88',
            ],
            'ccaa' => [
                ['name' => 'GALICIA', 'n' => 33, 'nC' => 22, 'nI' => 11, 'tFor' => 122.45, 'tArb' => 100.1, 'tNoArb' => 22.35, 'tHerb' => 0],
            ],
            'sinHerb' => ['GALICIA'],
        ];
    }

    /** @param array<string,mixed>|null $data */
    public static function document(?array $data = null): string
    {
        $data ??= self::data();
        $method = '<section id="metodo"><p>Fuentes. CCAA hasta el 30/11/2025; EFFIS posterior.</p>';
        if (\is_array($data['sinHerb'] ?? null) && \in_array('GALICIA', $data['sinHerb'], true)) {
            $method .= '<p>Sin diferenciación: GALICIA y otra comunidad. El dato de origen no la distingue.</p>';
        }
        $method .= '</section>';

        return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Informe MITECO-CCAA-EFFIS 2025 — ESPAÑA</title></head><body>'.$method.'<script>'."\n".'var D='.json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).";\n".'/* fictional fixture */</script></body></html>';
    }
}
