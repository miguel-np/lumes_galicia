<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Explicit local, read-only retrieval; never invoked by a visitor or scheduler. */
final readonly class IgeHistoricalYearReader
{
    public const ATTRIBUTION = 'Este produto emprega a API de datos do Instituto Galego de Estatística (IGE), pero non está certificado ou aprobado polo IGE';
    private const BASE_URL = 'https://www.ige.gal/igebdt/igeapi/json/datos/';
    private const MAX_BYTES = 2_097_152;

    public function __construct(
        private HttpClientInterface $httpClient,
        private IgeHistoricalTableValidator $validator,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /** @return array{source_url:string,table:int,year:int,retrieved_at:string,sha256:string,row_count:int,attribution:string,data:array{variables:list<string>,datos:list<list<int|string>>}} */
    public function read(int $table, int $year): array
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Official source validation is local only.');
        }
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        if (!((238 === $table && $year >= 2001 && $year <= 2006) || (3726 === $table && $year >= 2007 && $year < (int) $now->format('Y')))) {
            throw new \InvalidArgumentException('Unsupported IGE table or completed year.');
        }
        $url = self::BASE_URL.sprintf('%d/1:%d', $table, $year);
        $body = $this->fetch($url);
        $data = (new IgeHistoricalYearContract($this->validator))->validate($this->decode($body), $table, $year);

        return ['source_url' => $url, 'table' => $table, 'year' => $year, 'retrieved_at' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM), 'sha256' => hash('sha256', $body), 'row_count' => \count($data['datos']), 'attribution' => self::ATTRIBUTION, 'data' => $data];
    }

    private function fetch(string $url): string
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 0,
                'verify_peer' => true,
                'verify_host' => true,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > self::MAX_BYTES || $size > self::MAX_BYTES) {
                        throw new \UnexpectedValueException('IGE response too large.');
                    }
                },
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('IGE source unavailable.');
            }
            $types = $response->getHeaders(false)['content-type'] ?? [];
            if (1 !== \count($types) || 1 !== preg_match('/\Atext\/plain\s*;\s*charset\s*=\s*ISO-8859-1\z/i', $types[0])) {
                throw new \UnexpectedValueException('Unexpected IGE document type or encoding.');
            }
            $body = $response->getContent(false);
            if ('' === $body || \strlen($body) > self::MAX_BYTES) {
                throw new \UnexpectedValueException('Invalid IGE document size.');
            }

            return $body;
        } catch (TransportExceptionInterface) {
            throw new \UnexpectedValueException('IGE source unavailable.');
        }
    }

    /** @return array<string,mixed> */
    private function decode(string $body): array
    {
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

        return get_object_vars($payload);
    }
}
