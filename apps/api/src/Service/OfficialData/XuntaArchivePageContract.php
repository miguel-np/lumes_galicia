<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Shared source identity/date envelope for archived Xunta notices.
 *
 * @phpstan-type Page array{notice_id:string,title:string,published_date:string,body:\DOMElement}
 */
final class XuntaArchivePageContract
{
    private const MONTHS = [1 => 'xaneiro', 'febreiro', 'marzo', 'abril', 'maio', 'xuño', 'xullo', 'agosto', 'setembro', 'outubro', 'novembro', 'decembro'];
    private const DEPARTMENT_LINK = 'https://www.xunta.gal/gl/notas-de-prensa?departamento=Taxonomias/Web/Novas/Departamentos/Medio_Rural/';

    /** @return Page */
    public function decode(string $raw, string $url, \DateTimeImmutable $retrievedAt): array
    {
        $id = XuntaRuralFeedContract::noticeId($url);
        $xpath = $this->parse($raw);
        $root = '//*[@id="audioContido"]';
        $this->one($xpath, $root);
        $canonical = str_replace('www.xunta.gal/gl/', 'www.xunta.gal/', $url).'?langId=gl_ES';
        if ($canonical !== $this->one($xpath, '//head/meta[@property="og:url"]')->getAttribute('content')
            || 'Xunta de Galicia' !== $this->one($xpath, '//head/meta[@property="og:site_name"]')->getAttribute('content')
            || self::DEPARTMENT_LINK !== $this->one($xpath, $root.'//*[contains(concat(" ", normalize-space(@class), " "), " contedor__ext__etiquetas ")]//a[@href="'.self::DEPARTMENT_LINK.'"]')->getAttribute('href')) {
            throw new \UnexpectedValueException('Unrecognized Xunta notice source markers.');
        }
        $title = $this->text($xpath, $root.'//h2[contains(concat(" ", normalize-space(@class), " "), " contedor__ext__titulo ")]');
        $publication = $this->text($xpath, $root.'//*[@id="dataOculta"]');
        $date = $this->parseDate($publication, $retrievedAt);
        $visibleDate = \sprintf('Santiago de Compostela, %d de %s de %s', (int) $date->format('j'), self::MONTHS[(int) $date->format('n')], $date->format('Y'));
        $updated = $this->text($xpath, $root.'//*[contains(concat(" ", normalize-space(@class), " "), " contedor__ext__ultima__modificacion ")]//span');
        $body = $this->one($xpath, $root.'//*[contains(concat(" ", normalize-space(@class), " "), " contedor__ext__corpo ")]');
        if ($visibleDate !== self::paragraph($body, 1) || $date->format('d/m/Y') !== $updated) {
            throw new \UnexpectedValueException('Ambiguous Xunta publication or revision date.');
        }

        return ['notice_id' => $id, 'title' => $title, 'published_date' => $publication, 'body' => $body];
    }

    public static function paragraph(\DOMElement $body, int $ordinal): string
    {
        return self::optionalParagraph($body, $ordinal) ?? throw new \UnexpectedValueException('Missing Xunta article paragraph.');
    }

    public static function optionalParagraph(\DOMElement $body, int $ordinal): ?string
    {
        $count = 0;
        foreach ($body->childNodes as $child) {
            if ($child instanceof \DOMElement && 'p' === $child->tagName) {
                ++$count;
                if ($ordinal === $count) {
                    $text = self::normalizedText($child, true);

                    return '' === $text ? null : $text;
                }
            }
        }

        return null;
    }

    public static function normalizedText(\DOMElement $element, bool $allowEmpty = false): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $element->textContent));
        if ((!$allowEmpty && '' === $value) || \strlen($value) > 4096) {
            throw new \UnexpectedValueException('Unexpected Xunta article text.');
        }

        return $value;
    }

    private function parse(string $raw): \DOMXPath
    {
        if ('' === $raw || \strlen($raw) > XuntaRuralFeedContract::MAX_BYTES || !mb_check_encoding($raw, 'UTF-8') || preg_match('/<!\s*(?:ENTITY|DOCTYPE\s+[^>]*(?:SYSTEM|PUBLIC|\[))/i', $raw)) {
            throw new \UnexpectedValueException('Invalid Xunta article.');
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (!$document->loadHTML('<?xml encoding="UTF-8">'.$raw, LIBXML_NONET)) {
                throw new \UnexpectedValueException('Unrecognized Xunta article HTML.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new \DOMXPath($document);
    }

    private function one(\DOMXPath $xpath, string $expression): \DOMElement
    {
        $nodes = $xpath->query($expression);
        $node = false !== $nodes && 1 === $nodes->length ? $nodes->item(0) : null;
        if (!$node instanceof \DOMElement) {
            throw new \UnexpectedValueException('Missing or ambiguous Xunta article field.');
        }

        return $node;
    }

    private function text(\DOMXPath $xpath, string $expression): string
    {
        return self::normalizedText($this->one($xpath, $expression));
    }

    private function parseDate(string $value, \DateTimeImmutable $retrievedAt): \DateTimeImmutable
    {
        $local = new \DateTimeZone('Europe/Madrid');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $local);
        if (false === $date || $date->format('Y-m-d') !== $value || str_starts_with($value, '0000-')
            || $value >= $retrievedAt->setTimezone($local)->format('Y-m-d')) {
            throw new \UnexpectedValueException('Not a validated archived Xunta date.');
        }

        return $date;
    }
}
