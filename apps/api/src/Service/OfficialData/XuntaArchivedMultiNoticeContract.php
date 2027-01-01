<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Partitions an official archived multi-incident bulletin for human review.
 * Headings are labels, not verified incident IDs, geometry or current status.
 *
 * @phpstan-type Section array{ordinal:int,province_label:string,heading_status:'active'|'stabilized'|'controlled'|'extinguished',heading_location_label:string,body_sha256:string,review_required:true}
 * @phpstan-type MultiResult array{notice_id:string,source_url:string,sha256:string,retrieved_at:string,published_date:string,updated_date:string,reported_cutoff_at:string,evidence_type:'historical_multi_notice_review',section_count:int,sections:list<Section>}
 */
final readonly class XuntaArchivedMultiNoticeContract
{
    private const PROVINCES = ['A CORUÑA' => 'A Coruña', 'LUGO' => 'Lugo', 'OURENSE' => 'Ourense', 'PONTEVEDRA' => 'Pontevedra'];

    public function __construct(private OfficialNoticeClock $clock, private XuntaArchivePageContract $page = new XuntaArchivePageContract())
    {
    }

    /** @return MultiResult */
    public function decode(string $raw, string $url, \DateTimeImmutable $retrievedAt): array
    {
        $page = $this->page->decode($raw, $url, $retrievedAt);
        $published = $page['published_date'];
        $intro = XuntaArchivePageContract::paragraph($page['body'], 2);
        if (1 !== preg_match('/\AMedio [Rr]ural informa da situación dos lumes forestais con datos recollidos ata as ([0-9]{2},[0-9]{2}) h\. de hoxe\z/u', $page['title'], $m)
            || 'A Consellería do Medio Rural informa da situación dos incendios forestais rexistrados en Galicia con datos recollidos ata as '.$m[1].' horas de hoxe.' !== $intro) {
            throw new \UnexpectedValueException('Unrecognized Xunta bulletin cutoff.');
        }
        $cutoff = $this->clock->resolve($published, 'today', str_replace(',', ':', $m[1]))['instant'];
        $sections = $this->sections($page['body']);

        return [
            'notice_id' => $page['notice_id'],
            'source_url' => $url,
            'sha256' => hash('sha256', $raw),
            'retrieved_at' => $retrievedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM),
            'published_date' => $published,
            'updated_date' => $published,
            'reported_cutoff_at' => $cutoff,
            'evidence_type' => 'historical_multi_notice_review',
            'section_count' => \count($sections),
            'sections' => $sections,
        ];
    }

    /** @return list<Section> */
    private function sections(\DOMElement $body): array
    {
        $elements = [];
        foreach ($body->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $elements[] = $child;
            } elseif ($child instanceof \DOMText && '' !== trim($child->textContent)) {
                throw new \UnexpectedValueException('Unexpected loose Xunta bulletin content.');
            }
        }
        if (\count($elements) < 3 || 'p' !== $elements[0]->tagName || 'p' !== $elements[1]->tagName || \count($elements) > 250) {
            throw new \UnexpectedValueException('Unexpected Xunta bulletin structure.');
        }
        $sections = [];
        $seen = [];
        $province = null;
        $provinceHasSection = false;
        $heading = null;
        $paragraphs = [];
        $footer = false;
        foreach (\array_slice($elements, 2) as $element) {
            $text = XuntaArchivePageContract::normalizedText($element, true);
            if ('' === $text) {
                continue;
            }
            if ($footer) {
                throw new \UnexpectedValueException('Unexpected content after Xunta bulletin footer.');
            }
            if ('h2' === $element->tagName || $this->isStrongHeading($element)
                || ('p' === $element->tagName && str_starts_with($text, 'A Consellería do Medio Rural lembra'))) {
                if (null !== $heading) {
                    $sections[] = $this->finish($heading, $paragraphs, \count($sections) + 1);
                    $heading = null;
                    $paragraphs = [];
                }
                if ('h2' === $element->tagName) {
                    if (null !== $province && !$provinceHasSection) {
                        throw new \UnexpectedValueException('Province without Xunta bulletin section.');
                    }
                    $province = self::PROVINCES[$text] ?? throw new \UnexpectedValueException('Unknown Xunta bulletin province.');
                    $provinceHasSection = false;
                    continue;
                }
                if (str_starts_with($text, 'A Consellería do Medio Rural lembra')) {
                    $footer = true;
                    continue;
                }
                if (null === $province) {
                    throw new \UnexpectedValueException('Missing Xunta bulletin province.');
                }
                $heading = $this->heading($province, $text);
                $identity = $province.'|'.mb_strtolower($heading['heading_location_label']);
                if (isset($seen[$identity])) {
                    throw new \UnexpectedValueException('Duplicate Xunta bulletin section label.');
                }
                $seen[$identity] = true;
                $provinceHasSection = true;
                continue;
            }
            if ('p' !== $element->tagName || null === $heading || 1 === preg_match('/\A(?:Activo|Estabilizado|Controlado|Extinguido)\s/u', $text)) {
                throw new \UnexpectedValueException('Unsectioned Xunta bulletin contents.');
            }
            $paragraphs[] = $text;
        }
        if (null !== $heading) {
            $sections[] = $this->finish($heading, $paragraphs, \count($sections) + 1);
        }
        if (!$provinceHasSection || [] === $sections || \count($sections) > 100) {
            throw new \UnexpectedValueException('Unexpected Xunta bulletin section count.');
        }

        return $sections;
    }

    private function isStrongHeading(\DOMElement $element): bool
    {
        if ('p' !== $element->tagName) {
            return false;
        }
        $strong = $element->getElementsByTagName('strong');
        $node = 1 === $strong->length ? $strong->item(0) : null;

        return $node instanceof \DOMElement && $node->parentNode === $element
            && XuntaArchivePageContract::normalizedText($element) === XuntaArchivePageContract::normalizedText($node);
    }

    /** @return array{province_label:string,heading_status:'active'|'stabilized'|'controlled'|'extinguished',heading_location_label:string} */
    private function heading(string $province, string $text): array
    {
        if (1 !== preg_match('/\A(Activo|Estabilizado|Controlado|Extinguido) ([\p{L}\p{M}][\p{L}\p{M} -]{0,150})\z/u', $text, $m)) {
            throw new \UnexpectedValueException('Unrecognized Xunta bulletin heading.');
        }

        return [
            'province_label' => $province,
            'heading_status' => match ($m[1]) {
                'Activo' => 'active',
                'Estabilizado' => 'stabilized',
                'Controlado' => 'controlled',
                'Extinguido' => 'extinguished',
            },
            'heading_location_label' => $m[2],
        ];
    }

    /**
     * @param array{province_label:string,heading_status:'active'|'stabilized'|'controlled'|'extinguished',heading_location_label:string} $heading
     * @param list<string>                                                                                                                $paragraphs
     *
     * @return Section
     */
    private function finish(array $heading, array $paragraphs, int $ordinal): array
    {
        if ([] === $paragraphs || \count($paragraphs) > 10) {
            throw new \UnexpectedValueException('Missing or excessive Xunta bulletin section body.');
        }

        return ['ordinal' => $ordinal] + $heading + ['body_sha256' => hash('sha256', implode("\n", $paragraphs)), 'review_required' => true];
    }
}
