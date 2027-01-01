<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * A partial official news feed, never an exhaustive incident registry.
 *
 * @phpstan-type Candidate array{notice_id:string,source_url:string,published_at:string}
 * @phpstan-type FeedResult array{coverage:'limited_recent_news',item_count:int,sha256:string,earliest_published_at:string,latest_published_at:string,candidates:list<Candidate>}
 */
final class XuntaRuralFeedContract
{
    public const SOURCE_URL = 'https://www.xunta.gal/gl/novas_rss.htm?category=Taxonomias/Web/Novas/Departamentos/Medio_Rural/';
    public const MAX_BYTES = 2097152;

    /** @return FeedResult */
    public function decode(string $raw, \DateTimeImmutable $retrievedAt): array
    {
        $channel = $this->parseChannel($raw);
        $document = $channel->ownerDocument;
        if (!$document instanceof \DOMDocument) {
            throw new \UnexpectedValueException('Missing Xunta feed document.');
        }
        $items = (new \DOMXPath($document))->query('./item', $channel);
        if (false === $items || $items->length < 1 || $items->length > 100) {
            throw new \UnexpectedValueException('Unexpected Xunta feed size.');
        }

        $candidates = [];
        $seen = [];
        $dates = [];
        foreach ($items as $item) {
            if (!$item instanceof \DOMElement) {
                throw new \UnexpectedValueException('Invalid Xunta feed item.');
            }
            $title = $this->field($item, 'title');
            $url = $this->field($item, 'link');
            $id = self::noticeId($url);
            $published = $this->publishedAt($this->field($item, 'pubDate'), $retrievedAt);
            if ($url !== $this->field($item, 'guid') || isset($seen[$id])) {
                throw new \UnexpectedValueException('Ambiguous Xunta feed identity.');
            }
            $seen[$id] = true;
            $dates[] = $published;
            if ($this->isCandidate($title)) {
                $candidates[] = ['notice_id' => $id, 'source_url' => $url, 'published_at' => $published];
            }
        }

        if ([] === $dates) {
            throw new \UnexpectedValueException('No validated Xunta news items.');
        }

        return [
            'coverage' => 'limited_recent_news',
            'item_count' => $items->length,
            'sha256' => hash('sha256', $raw),
            'earliest_published_at' => min($dates),
            'latest_published_at' => max($dates),
            'candidates' => $candidates,
        ];
    }

    public static function noticeId(string $url): string
    {
        if (1 !== preg_match('~\Ahttps://www\.xunta\.gal/gl/notas-de-prensa/-/nova/([0-9]{6})/[a-z0-9-]+\z~D', $url, $matches)) {
            throw new \UnexpectedValueException('Unexpected Xunta notice URL.');
        }

        return $matches[1];
    }

    private function parseChannel(string $raw): \DOMElement
    {
        if ('' === $raw || \strlen($raw) > self::MAX_BYTES || !mb_check_encoding($raw, 'UTF-8') || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $raw)) {
            throw new \UnexpectedValueException('Invalid Xunta document.');
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (!$document->loadXML($raw, LIBXML_NONET) || (null !== $document->encoding && 0 !== strcasecmp($document->encoding, 'UTF-8')) || null !== $document->doctype || 'rss' !== $document->documentElement?->tagName || '2.0' !== $document->documentElement->getAttribute('version')) {
                throw new \UnexpectedValueException('Invalid Xunta RSS.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $channels = (new \DOMXPath($document))->query('/rss/channel');
        $channel = false !== $channels && 1 === $channels->length ? $channels->item(0) : null;
        if (!$channel instanceof \DOMElement
            || 'RSS do Portal da Xunta de Galicia' !== $this->field($channel, 'title')
            || 'Novas da Xunta - C. do Medio Rural' !== $this->field($channel, 'description')
            || 'gl' !== $this->field($channel, 'language')
            || 'https://www.xunta.gal/' !== $this->field($channel, 'link')) {
            throw new \UnexpectedValueException('Unexpected Xunta feed channel.');
        }

        return $channel;
    }

    private function field(\DOMElement $element, string $name): string
    {
        $value = null;
        foreach ($element->childNodes as $child) {
            if (!$child instanceof \DOMElement || $name !== $child->tagName || null !== $child->namespaceURI) {
                continue;
            }
            if (null !== $value || $child->getElementsByTagName('*')->length > 0) {
                throw new \UnexpectedValueException('Ambiguous Xunta feed field.');
            }
            $value = trim($child->textContent);
        }
        if (null === $value || '' === $value || \strlen($value) > 4096) {
            throw new \UnexpectedValueException('Missing or invalid Xunta feed field.');
        }

        return $value;
    }

    private function publishedAt(string $value, \DateTimeImmutable $retrievedAt): string
    {
        $date = \DateTimeImmutable::createFromFormat('!D, d M Y H:i:s O', $value);
        if (false === $date || $date->format('D, d M Y H:i:s O') !== $value || $date > $retrievedAt
            || $date->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('O') !== $date->format('O')) {
            throw new \UnexpectedValueException('Invalid Xunta publication date.');
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
    }

    private function isCandidate(string $title): bool
    {
        return 1 === preg_match('/\A(?:activ[oa]s?|controlad[oa]s?|estabilizad[oa]s?|extinguid[oa]s?|medio rural informa da situación)\b/iu', $title)
            && 1 === preg_match('/\b(?:incendios?|lumes?|lume)\b/iu', $title)
            && 1 === preg_match('/\b(?:forestal|forestais)\b/iu', $title);
    }
}
