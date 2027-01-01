<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/** Observed IGE table contract. Row counts check response shape, not real-world coverage. */
final readonly class IgeHistoricalYearContract
{
    private const DISTRICTS = ['Galicia', 'A Coruña', 'Lugo', 'Ourense', 'Pontevedra', 'Distrito I - Ferrol', 'Distrito II - Bergantiños-Mariñas Coruñesas', 'Distrito III - Santiago-Meseta Interior', 'Distrito IV - O Barbanza', 'Distrito V - Fisterra', 'Distrito VI - A Mariña Lucense', 'Distrito VII - A Fonsagrada-Os Ancares', 'Distrito VIII- Terra de Lemos', 'Distrito IX - Lugo-Sarria', 'Distrito X - Terra Chá', 'Distrito XI - O Ribeiro-Arenteiro', 'Distrito XII - Miño-A Arnoia', 'Distrito XIII - Valdeorras-Trives', 'Distrito XIV - Verín-Viana', 'Distrito XV - A Limia', 'Distrito XVI - Deza-Tabeirós', 'Distrito XVII - O Condado-A Paradanta', 'Distrito XVIII - Vigo-Baixo Miño', 'Distrito XIX - Caldas-O Salnés'];
    private const METRIC_COUNT = 'Número de incendios forestais';
    private const DISTRICT_METRICS = [self::METRIC_COUNT, 'Superficie total (ha)', 'Superficie arborada (ha)', 'Superfice rasa (ha)'];
    private const MUNICIPAL_METRICS = [self::METRIC_COUNT, 'Superficie arborada (Ha)', 'Superfice rasa (Ha)'];
    private const DISTRICT_COLUMNS = ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'Distritos forestais', 'DatoN', 'DatoT'];
    private const MUNICIPAL_COLUMNS = ['Incendios e superficie afectada', 'CodTempo', 'Tempo', 'CodEspazo', 'Espazo', 'DatoN', 'DatoT'];

    public function __construct(private IgeHistoricalTableValidator $validator)
    {
    }

    public const MAX_BYTES = 2_097_152;

    public static function sourceUrl(int $table, int $year, \DateTimeImmutable $now): string
    {
        if (!((238 === $table && $year >= 2001 && $year <= 2006) || (3726 === $table && $year >= 2007 && $year < (int) $now->format('Y')))) {
            throw new \InvalidArgumentException('Unsupported IGE table or completed year.');
        }

        return sprintf('https://www.ige.gal/igebdt/igeapi/json/datos/%d/1:%d', $table, $year);
    }

    /** @return array{variables:list<string>,datos:list<list<int|string>>} */
    public function decode(string $body, int $table, int $year): array
    {
        if (!\in_array($table, [238, 3726], true) || '' === $body || \strlen($body) > self::MAX_BYTES) {
            throw new \UnexpectedValueException('Invalid IGE document selection or size.');
        }
        $utf8 = iconv('ISO-8859-1', 'UTF-8', $body);
        if (false === $utf8) {
            throw new \UnexpectedValueException('Unexpected IGE document encoding.');
        }

        try {
            $payload = json_decode($utf8, false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \UnexpectedValueException('Invalid IGE JSON response.');
        }
        if (!$payload instanceof \stdClass) {
            throw new \UnexpectedValueException('Invalid IGE JSON envelope.');
        }

        return $this->validate(get_object_vars($payload), $table, $year);
    }

    /**
     * @param array<string,mixed> $payload
     *
     * @return array{variables:list<string>,datos:list<list<int|string>>}
     */
    private function validate(array $payload, int $table, int $year): array
    {
        $district = 3726 === $table;
        $validated = $this->validator->validate($payload, $district ? self::DISTRICT_COLUMNS : self::MUNICIPAL_COLUMNS, [0, 1, 3], $district ? [3] : []);
        $metrics = $district ? self::DISTRICT_METRICS : self::MUNICIPAL_METRICS;
        $regions = [];
        foreach ($validated['datos'] as $row) {
            $metric = (string) $row[0];
            if ((string) $year !== $row[1] || (string) $year !== $row[2] || !\in_array($metric, $metrics, true)) {
                throw new \UnexpectedValueException('Unexpected IGE year or metric.');
            }
            $region = $district ? rtrim((string) $row[3], ' ') : (string) $row[3];
            if (!$district && !$this->validMunicipalCode($region, (string) $row[4])) {
                throw new \UnexpectedValueException('Unexpected IGE territory code or label.');
            }
            $count = $row[\count($row) - 2];
            if (self::METRIC_COUNT === $metric && '' !== $count && 1 !== preg_match('/\A\d+\z/', (string) $count)) {
                throw new \UnexpectedValueException('Fractional IGE fire statistic.');
            }
            $regions[$metric][] = $region;
        }
        $this->assertGrid($regions, $metrics, $district);

        return $validated;
    }

    private function validMunicipalCode(string $code, string $label): bool
    {
        return (\in_array($code, ['12', '15', '27', '32', '36'], true) || 1 === preg_match('/\A(?:15|27|32|36)\d{2,3}\z/', $code))
            && str_starts_with($label, $code.' ') && '' !== trim(substr($label, \strlen($code) + 1));
    }

    /**
     * @param array<string,list<string>> $regions
     * @param list<string>               $metrics
     */
    private function assertGrid(array $regions, array $metrics, bool $district): void
    {
        $expected = $district ? self::DISTRICTS : ($regions[self::METRIC_COUNT] ?? []);
        $expectedCount = $district ? 24 : 375;
        if (\count($expected) !== $expectedCount || (!$district && [] !== array_diff(['12', '15', '27', '32', '36'], $expected))) {
            throw new \UnexpectedValueException('Incomplete IGE geographic classification.');
        }
        sort($expected, SORT_STRING);
        foreach ($metrics as $metric) {
            $observed = $regions[$metric] ?? [];
            sort($observed, SORT_STRING);
            if ($observed !== $expected) {
                throw new \UnexpectedValueException('Incomplete or inconsistent IGE year.');
            }
        }
    }
}
