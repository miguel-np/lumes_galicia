<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Extracts conservative historical facts from reviewed Xunta notice shapes.
 * A local byte parser cannot authenticate transport, identify an incident, or
 * establish its current status. Unsupported shapes require human review.
 *
 * @phpstan-type Status 'active'|'stabilized'|'controlled'|'extinguished'
 * @phpstan-type Area array{amount:string,unit:'ha'|'m2',qualification:'final'|'reported'|'lower_bound'|'provisional_estimate'|'approximate_estimate'}
 * @phpstan-type Place array{province:'coruñés'|'lucense'|'ourensán'|'pontevedrés',municipality:string,parish:string,conato:bool,status:Status}
 * @phpstan-type ArchivedNotice array{notice_id:string,source_url:string,sha256:string,retrieved_at:string,published_date:string,updated_date:string,reported_status:Status,municipality:string,province:string,parish:string,reported_area:Area,reported_status_since:?string,reported_ignition_at:?string,evidence_type:'historical_official_notice'}
 */
final readonly class XuntaArchivedNoticeContract
{
    private const PROVINCES = ['coruñés' => 'A Coruña', 'lucense' => 'Lugo', 'ourensán' => 'Ourense', 'pontevedrés' => 'Pontevedra'];

    public function __construct(private OfficialNoticeClock $clock, private XuntaArchivePageContract $page = new XuntaArchivePageContract())
    {
    }

    /** @return ArchivedNotice */
    public function decode(string $raw, string $url, \DateTimeImmutable $retrievedAt): array
    {
        $page = $this->page->decode($raw, $url, $retrievedAt);
        $publication = $page['published_date'];
        $body = XuntaArchivePageContract::paragraph($page['body'], 2);
        $place = $this->parsePlace($page['title']);
        $detail = 'active' === $place['status'] ? (XuntaArchivePageContract::optionalParagraph($page['body'], 3) ?? '') : XuntaArchivePageContract::paragraph($page['body'], 3);
        $facts = $this->parseFacts($body, $detail, $publication, $place);
        if (null !== $facts['ignition'] && null !== $facts['instant'] && $facts['ignition'] > $facts['instant']) {
            throw new \UnexpectedValueException('Xunta source ignition follows stated status onset.');
        }

        return [
            'notice_id' => $page['notice_id'],
            'source_url' => $url,
            'sha256' => hash('sha256', $raw),
            'retrieved_at' => $retrievedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM),
            'published_date' => $publication,
            'updated_date' => $publication,
            'reported_status' => $place['status'],
            'municipality' => $place['municipality'],
            'province' => self::PROVINCES[$place['province']],
            'parish' => $place['parish'],
            'reported_area' => $facts['area'],
            'reported_status_since' => $facts['instant'],
            'reported_ignition_at' => $facts['ignition'],
            'evidence_type' => 'historical_official_notice',
        ];
    }

    /** @return Place */
    private function parsePlace(string $title): array
    {
        if (1 !== preg_match('/\A(Activo|Estabilizado|Controlado|Extinguido) (o incendio forestal do|un incendio forestal no|un conato de incendio forestal no) concello (coruñés|lucense|ourensán|pontevedrés) de ([\p{L}\p{M} -]+), parroquia (d[aeo] [\p{L}\p{M} -]+)(?:, que (?:afectou|afecta) [^,]+)?\z/u', $title, $m)) {
            throw new \UnexpectedValueException('Unsupported Xunta notice title.');
        }

        $status = match ($m[1]) {
            'Activo' => 'active',
            'Estabilizado' => 'stabilized',
            'Controlado' => 'controlled',
            'Extinguido' => 'extinguished',
        };
        $conato = 'un conato de incendio forestal no' === $m[2];
        if ($conato && 'extinguished' !== $status) {
            throw new \UnexpectedValueException('Unsupported conato status.');
        }

        return ['province' => $m[3], 'municipality' => trim($m[4]), 'parish' => trim($m[5]), 'conato' => $conato, 'status' => $status];
    }

    /**
     * @param Place $place
     *
     * @return array{area:Area,instant:?string,ignition:?string}
     */
    private function parseFacts(string $body, string $detail, string $publication, array $place): array
    {
        $location = preg_quote('no concello '.$place['province'].' de '.$place['municipality'].', parroquia '.$place['parish'], '~');
        if ($place['conato']) {
            if (1 !== preg_match('~\AA Consellería do Medio Rural informa dun conato de incendio forestal, xa extinguido, que se rexistrou '.$location.', e que afectou ([0-9]+(?:,[0-9]+)?) metros cadrados(?:[ .])~u', $body, $m)
                || 1 !== preg_match('/\bquedou extinguido\b/u', $detail)) {
                throw new \UnexpectedValueException('Unrecognized conato statement.');
            }

            return ['area' => ['amount' => $this->amount($m[1]), 'unit' => 'm2', 'qualification' => 'reported'], 'instant' => null, 'ignition' => null];
        }
        if ('active' === $place['status']) {
            return $this->parseActive($body, $detail, $publication, $location);
        }
        $status = match ($place['status']) {
            'extinguished' => 'extinguido',
            'controlled' => 'controlado',
            'stabilized' => 'estabilizado',
        };
        $locationName = preg_quote('concello '.$place['province'].' de '.$place['municipality'].', parroquia '.$place['parish'], '~');
        $prefix = '~\AA Consellería do Medio Rural informa (?:de )?que (?:o|un) incendio(?: forestal)? (?:rexistrado no|do) '.$locationName.', ';
        if (1 === preg_match($prefix.'quedou '.$status.' (.*)\.\z~u', $body, $m)) {
            $time = $m[1];
        } elseif ('extinguished' !== $place['status'] && 1 === preg_match($prefix.'está '.$status.' desde as ([0-9]{2},[0-9]{2} horas de hoxe)\.\z~u', $body, $m)) {
            $time = 'ás '.$m[1];
        } else {
            throw new \UnexpectedValueException('Unrecognized Xunta status statement.');
        }

        return ['area' => $this->parseArea($detail, $place['status']), 'instant' => $this->resolveTime($publication, $time), 'ignition' => $this->parseIgnition($publication, $detail)];
    }

    /** @return array{area:Area,instant:?string,ignition:?string} */
    private function parseActive(string $body, string $detail, string $publication, string $location): array
    {
        if (1 === preg_match('~\AA Consellería do Medio Rural informa de que permanece activo desde as ([0-9]{2},[0-9]{2}) horas de hoxe un incendio forestal '.$location.'\. Segundo as últimas estimacións provisionais, este lume supera as ([0-9]+(?:,[0-9]+)?) hectáreas\.\z~u', $body, $m)) {
            return [
                'area' => ['amount' => $this->amount($m[2]), 'unit' => 'ha', 'qualification' => 'lower_bound'],
                'instant' => $this->clock->resolve($publication, 'today', str_replace(',', ':', $m[1]))['instant'],
                'ignition' => null,
            ];
        }
        if (1 === preg_match('~\AA Consellería do Medio Rural informa dun incendio forestal, activo arestora, que se rexistra '.$location.'\. O lume iniciouse ás ([0-9]{2},[0-9]{2}) horas de hoxe e segundo as últimas estimacións provisionais supera as ([0-9]+(?:,[0-9]+)?) hectáreas\.(?: Para a súa extinción mobilizáronse polo de agora [0-9\p{L}\p{M}, -]+\.)?\z~u', $body, $m)) {
            return [
                'area' => ['amount' => $this->amount($m[2]), 'unit' => 'ha', 'qualification' => 'lower_bound'],
                'instant' => null,
                'ignition' => $this->clock->resolve($publication, 'today', str_replace(',', ':', $m[1]))['instant'],
            ];
        }

        if (1 === preg_match('~\AA Consellería do Medio Rural informa que está activo, desde as ([0-9]{2},[0-9]{2}) horas de hoxe, un incendio forestal rexistrado '.$location.'(?:, dentro do Parque Natural [\p{L}\p{M} -]+)?\.?\z~u', $body, $m)
            && 1 === preg_match('/\ASegundo as últimas estimacións provisionais, este lume afecta unha superficie de ([0-9]+(?:,[0-9]+)?) hectáreas\.(?: Para a súa extinción mobilizáronse [0-9\p{L}\p{M}, -]+\.)?\z/u', $detail, $area)) {
            return [
                'area' => ['amount' => $this->amount($area[1]), 'unit' => 'ha', 'qualification' => 'provisional_estimate'],
                'instant' => $this->clock->resolve($publication, 'today', str_replace(',', ':', $m[1]))['instant'],
                'ignition' => null,
            ];
        }

        throw new \UnexpectedValueException('Unsupported active Xunta statement.');
    }

    private function parseIgnition(string $publication, string $detail): ?string
    {
        if (1 !== preg_match('/\A(?:Este lume|O lume) iniciouse ás ([0-9]{2},[0-9]{2}) horas de (hoxe|onte)\b/u', $detail, $m)) {
            return null;
        }

        return $this->clock->resolve($publication, 'hoxe' === $m[2] ? 'today' : 'yesterday', str_replace(',', ':', $m[1]))['instant'];
    }

    /** @return Area */
    private function parseArea(string $detail, string $status): array
    {
        if ('extinguished' === $status) {
            if (1 !== substr_count($detail, 'finalmente afectou unha superficie de') || 1 !== preg_match('/\bfinalmente afectou unha superficie de ([0-9]+(?:,[0-9]+)?) hectáreas\b/u', $detail, $m)) {
                throw new \UnexpectedValueException('Missing explicit final area.');
            }

            return ['amount' => $this->amount($m[1]), 'unit' => 'ha', 'qualification' => 'final'];
        }
        if (1 !== substr_count($detail, 'segundo as últimas estimacións provisionais')) {
            throw new \UnexpectedValueException('Missing or conflicting Xunta provisional estimates.');
        }
        if (1 === preg_match('/\bsegundo as últimas estimacións provisionais,? supera as ([0-9]+(?:,[0-9]+)?) hectáreas\b/u', $detail, $m)) {
            return ['amount' => $this->amount($m[1]), 'unit' => 'ha', 'qualification' => 'lower_bound'];
        }
        if (1 !== preg_match('/\bsegundo as últimas estimacións provisionais,? afecta unha superficie de (arredor das )?([0-9]+(?:,[0-9]+)?) hectáreas\b/u', $detail, $m)) {
            throw new \UnexpectedValueException('Missing explicit provisional estimate.');
        }

        return ['amount' => $this->amount($m[2]), 'unit' => 'ha', 'qualification' => '' === $m[1] ? 'provisional_estimate' : 'approximate_estimate'];
    }

    private function resolveTime(string $publication, string $text): ?string
    {
        if (1 === preg_match('/\Aás ([0-9]{2},[0-9]{2}) horas de hoxe\z/u', $text, $m)) {
            return $this->clock->resolve($publication, 'today', str_replace(',', ':', $m[1]))['instant'];
        }
        if (1 === preg_match('/\Aonte ás ([0-9]{2},[0-9]{2}) horas\z/u', $text, $m)) {
            return $this->clock->resolve($publication, 'yesterday', str_replace(',', ':', $m[1]))['instant'];
        }
        if (1 === preg_match('/\Aás (?:[01][0-9]|2[0-3]),[0-5][0-9] (?:horas|h)\z/u', $text)) {
            return null;
        }

        throw new \UnexpectedValueException('Unsupported Xunta observation time.');
    }

    private function amount(string $value): string
    {
        if (1 !== preg_match('/[1-9]/', $value) || \strlen($value) > 20) {
            throw new \UnexpectedValueException('Invalid reported Xunta area.');
        }

        return str_replace(',', '.', $value);
    }
}
