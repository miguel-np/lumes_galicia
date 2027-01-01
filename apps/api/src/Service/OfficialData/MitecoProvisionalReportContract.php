<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Extracts only the Galicia aggregate from a provisional mixed-source report.
 * Does not execute JavaScript, expose geometries or identify current incidents.
 *
 * @phpstan-type ReportResult array{coverage:'provisional_mixed_ccaa_effis',current_incident_status:'not_established',territory:'GALICIA',period_start:string,period_end:string,ccaa_advance_through:string,generated_date:string,generated_at_source:string,source_workbook:string,report_version:string,reported_sinistros:int,reported_conatos:int,reported_incendios:int,reported_forest_ha:string,reported_wooded_ha:string,reported_non_wooded_ha:string,reported_herbaceous_ha:?string,non_wooded_breakdown:'undifferentiated_non_wooded'|'differentiated',sha256:string}
 */
final class MitecoProvisionalReportContract
{
    public const SOURCE_URL = 'https://www.miteco.gob.es/content/dam/miteco/es/biodiversidad/temas/incendios-forestales/estimacion_provisional.html';
    public const MAX_BYTES = 4194304;

    /** @return ReportResult */
    public function decode(string $raw, \DateTimeImmutable $retrievedAt): array
    {
        [$title, $data, $method] = $this->parseDocument($raw);
        $meta = $data['meta'] ?? null;
        if (!\is_array($meta) || 'ESPAÑA' !== ($meta['ambito'] ?? null)) {
            throw new \UnexpectedValueException('Missing MITECO report identity.');
        }
        $year = $this->string($meta, 'curYear', '/\A20[0-9]{2}\z/D');
        if ("Informe MITECO-CCAA-EFFIS $year — ESPAÑA" !== $title) {
            throw new \UnexpectedValueException('Unexpected MITECO report identity.');
        }
        $start = $this->date($meta['d0'] ?? null);
        $end = $this->date($meta['d1'] ?? null);
        $cutoff = $this->date($meta['fechaAvance'] ?? null);
        $generated = $this->date($meta['fechaGen'] ?? null);
        $today = $retrievedAt->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('Y-m-d');
        if ($year.'-01-01' !== $start || !str_starts_with($end, $year.'-') || $start > $cutoff || $cutoff > $end || $end > $generated || $generated > $today) {
            throw new \UnexpectedValueException('Inconsistent MITECO report dates.');
        }

        $generatedSource = $this->string($meta, 'gen', '/\A[0-9]{2}\/[0-9]{2}\/[0-9]{4}, (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/D');
        $visibleDate = \DateTimeImmutable::createFromFormat('!d/m/Y', substr($generatedSource, 0, 10), new \DateTimeZone('UTC'));
        if (false === $visibleDate || $generated !== $visibleDate->format('Y-m-d') || substr($generatedSource, 0, 10) !== $visibleDate->format('d/m/Y')) {
            throw new \UnexpectedValueException('Inconsistent MITECO generation date.');
        }

        $row = $this->galicia($data['ccaa'] ?? null);
        $undifferentiated = $this->undifferentiated($data['sinHerb'] ?? null);
        $this->validateMethodology($method, $cutoff, $undifferentiated);
        $total = $this->count($row['n'] ?? null);
        $conatos = $this->count($row['nC'] ?? null);
        $incendios = $this->count($row['nI'] ?? null);
        $forest = $this->centiHectares($row['tFor'] ?? null);
        $wooded = $this->centiHectares($row['tArb'] ?? null);
        $nonWooded = $this->centiHectares($row['tNoArb'] ?? null);
        $herbaceous = $this->centiHectares($row['tHerb'] ?? null);
        if ($total !== $conatos + $incendios || $forest !== $wooded + $nonWooded + $herbaceous || ($undifferentiated && 0 !== $herbaceous)) {
            throw new \UnexpectedValueException('Inconsistent MITECO regional aggregate.');
        }

        return [
            'coverage' => 'provisional_mixed_ccaa_effis',
            'current_incident_status' => 'not_established',
            'territory' => 'GALICIA',
            'period_start' => $start,
            'period_end' => $end,
            'ccaa_advance_through' => $cutoff,
            'generated_date' => $generated,
            'generated_at_source' => $generatedSource,
            'source_workbook' => $this->string($meta, 'src', '/\A[\p{L}\p{N}_ .-]{1,120}\.xlsx\z/uD'),
            'report_version' => $this->string($meta, 'ver', '/\A[0-9]+(?:\.[0-9]+){1,2}\z/D'),
            'reported_sinistros' => $total,
            'reported_conatos' => $conatos,
            'reported_incendios' => $incendios,
            'reported_forest_ha' => $this->formatArea($forest),
            'reported_wooded_ha' => $this->formatArea($wooded),
            'reported_non_wooded_ha' => $this->formatArea($nonWooded + $herbaceous),
            'reported_herbaceous_ha' => $undifferentiated ? null : $this->formatArea($herbaceous),
            'non_wooded_breakdown' => $undifferentiated ? 'undifferentiated_non_wooded' : 'differentiated',
            'sha256' => hash('sha256', $raw),
        ];
    }

    /** @return array{string,array<string,mixed>,list<string>} */
    private function parseDocument(string $raw): array
    {
        if ('' === $raw || \strlen($raw) > self::MAX_BYTES || !mb_check_encoding($raw, 'UTF-8') || !str_starts_with($raw, '<!DOCTYPE html>')) {
            throw new \UnexpectedValueException('Invalid MITECO report.');
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (!$dom->loadHTML($raw, LIBXML_NONET) || 0 !== strcasecmp($dom->encoding ?? '', 'UTF-8')) {
                throw new \UnexpectedValueException('Invalid MITECO HTML.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $titles = $dom->getElementsByTagName('title');
        if (1 !== $titles->length || null === $titles->item(0)) {
            throw new \UnexpectedValueException('Missing MITECO document title.');
        }

        $json = null;
        foreach ($dom->getElementsByTagName('script') as $script) {
            if ($script->hasAttribute('src')) {
                continue;
            }
            $lines = explode("\n", ltrim($script->textContent), 2);
            $line = rtrim($lines[0], "\r");
            if (!str_starts_with($line, 'var D=')) {
                continue;
            }
            if (null !== $json || !str_ends_with($line, ';') || !isset($lines[1])) {
                throw new \UnexpectedValueException('Ambiguous MITECO data assignment.');
            }
            $json = substr($line, 6, -1);
        }

        if (null === $json || !str_starts_with($json, '{') || !str_ends_with($json, '}')) {
            throw new \UnexpectedValueException('Missing MITECO JSON report.');
        }

        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \UnexpectedValueException('Invalid MITECO JSON report.', previous: $exception);
        }
        if (!\is_array($data) || array_is_list($data)) {
            throw new \UnexpectedValueException('Invalid MITECO data structure.');
        }
        foreach ($data as $key => $_) {
            if (!\is_string($key)) {
                throw new \UnexpectedValueException('Invalid MITECO data key.');
            }
        }

        $sections = (new \DOMXPath($dom))->query('//section[@id="metodo"]');
        $section = false !== $sections && 1 === $sections->length ? $sections->item(0) : null;
        if (!$section instanceof \DOMElement) {
            throw new \UnexpectedValueException('Missing MITECO methodology.');
        }
        $method = [];
        foreach ($section->getElementsByTagName('p') as $paragraph) {
            $method[] = trim($paragraph->textContent);
        }

        return [trim($titles->item(0)->textContent), $data, $method];
    }

    /** @param list<string> $paragraphs */
    private function validateMethodology(array $paragraphs, string $cutoff, bool $undifferentiated): void
    {
        $sources = [];
        $galiciaFootnote = [];
        foreach ($paragraphs as $paragraph) {
            if (str_starts_with($paragraph, 'Fuentes.')) {
                $sources[] = $paragraph;
            }
            if (str_contains($paragraph, 'Sin diferenciación') && 1 === preg_match('/\bGALICIA\b/u', $paragraph)) {
                $galiciaFootnote[] = $paragraph;
            }
        }
        $visibleCutoff = substr($cutoff, 8, 2).'/'.substr($cutoff, 5, 2).'/'.substr($cutoff, 0, 4);
        if (1 !== \count($sources)
            || !str_contains($sources[0], 'CCAA')
            || !str_contains($sources[0], 'EFFIS')
            || !str_contains($sources[0], $visibleCutoff)
            || ($undifferentiated && (1 !== \count($galiciaFootnote) || !str_contains($galiciaFootnote[0], 'no la distingue')))
            || (!$undifferentiated && [] !== $galiciaFootnote)) {
            throw new \UnexpectedValueException('Inconsistent MITECO source methodology.');
        }
    }

    /** @return array<string,mixed> */
    private function galicia(mixed $rows): array
    {
        if (!\is_array($rows) || !array_is_list($rows) || [] === $rows || \count($rows) > 25) {
            throw new \UnexpectedValueException('Invalid MITECO territorial data.');
        }
        $found = null;
        foreach ($rows as $row) {
            if (!\is_array($row) || !\is_string($row['name'] ?? null)) {
                throw new \UnexpectedValueException('Invalid MITECO territory.');
            }
            if ('GALICIA' !== $row['name']) {
                continue;
            }
            if (null !== $found) {
                throw new \UnexpectedValueException('Duplicate MITECO territory.');
            }
            foreach ($row as $key => $_) {
                if (!\is_string($key)) {
                    throw new \UnexpectedValueException('Invalid MITECO regional field.');
                }
            }
            $found = $row;
        }

        return $found ?? throw new \UnexpectedValueException('Missing MITECO Galicia data.');
    }

    private function undifferentiated(mixed $flags): bool
    {
        if (!\is_array($flags) || !array_is_list($flags) || \count($flags) > 25) {
            throw new \UnexpectedValueException('Invalid MITECO area coverage flags.');
        }
        $seen = [];
        foreach ($flags as $flag) {
            if (!\is_string($flag) || '' === $flag || isset($seen[$flag])) {
                throw new \UnexpectedValueException('Invalid MITECO area coverage flag.');
            }
            $seen[$flag] = true;
        }

        return isset($seen['GALICIA']);
    }

    private function date(mixed $value): string
    {
        if (!\is_string($value) || 1 !== preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value)) {
            throw new \UnexpectedValueException('Invalid MITECO date.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new \UnexpectedValueException('Invalid MITECO date.');
        }

        return $value;
    }

    /** @param array<mixed,mixed> $values */
    private function string(array $values, string $key, string $pattern): string
    {
        $value = $values[$key] ?? null;
        if (!\is_string($value) || 1 !== preg_match($pattern, $value)) {
            throw new \UnexpectedValueException('Invalid MITECO report field.');
        }

        return $value;
    }

    private function count(mixed $value): int
    {
        if (!\is_int($value) || $value < 0 || $value > 10000000) {
            throw new \UnexpectedValueException('Invalid MITECO count.');
        }

        return $value;
    }

    private function centiHectares(mixed $value): int
    {
        if ((!\is_int($value) && !\is_float($value)) || !is_finite($value) || $value < 0 || $value > 3000000) {
            throw new \UnexpectedValueException('Invalid MITECO area.');
        }
        $scaled = $value * 100;
        $rounded = round($scaled);
        if (abs($scaled - $rounded) > 0.000001) {
            throw new \UnexpectedValueException('Unsupported MITECO area precision.');
        }

        return (int) $rounded;
    }

    private function formatArea(int $area): string
    {
        return sprintf('%d.%02d', intdiv($area, 100), $area % 100);
    }
}
