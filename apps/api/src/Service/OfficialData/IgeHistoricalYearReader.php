<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Explicit local, read-only retrieval; never invoked by a visitor or scheduler.
 *
 * @phpstan-type YearResult array{source_url:string,table:int,year:int,retrieved_at:string,sha256:string,row_count:int,attribution:string,data:array{variables:list<string>,datos:list<list<int|string>>}}
 */
final readonly class IgeHistoricalYearReader
{
    public const ATTRIBUTION = 'Este produto emprega a API de datos do Instituto Galego de Estatística (IGE), pero non está certificado ou aprobado polo IGE';

    public function __construct(
        private HttpClientInterface $httpClient,
        private IgeHistoricalYearContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /** @return YearResult */
    public function read(int $table, int $year): array
    {
        return $this->readDocument($table, $year)['result'];
    }

    /** @return array{result:YearResult,raw:string} */
    public function readDocument(int $table, int $year): array
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Official source validation is local only.');
        }
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        $url = IgeHistoricalYearContract::sourceUrl($table, $year, $now);
        $body = $this->fetch($url);
        $data = $this->contract->decode($body, $table, $year);
        $result = ['source_url' => $url, 'table' => $table, 'year' => $year, 'retrieved_at' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM), 'sha256' => hash('sha256', $body), 'row_count' => \count($data['datos']), 'attribution' => self::ATTRIBUTION, 'data' => $data];

        return ['result' => $result, 'raw' => $body];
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
                    if ($downloaded > IgeHistoricalYearContract::MAX_BYTES || $size > IgeHistoricalYearContract::MAX_BYTES) {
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
            if ('' === $body || \strlen($body) > IgeHistoricalYearContract::MAX_BYTES) {
                throw new \UnexpectedValueException('Invalid IGE document size.');
            }

            return $body;
        } catch (TransportExceptionInterface) {
            throw new \UnexpectedValueException('IGE source unavailable.');
        }
    }
}
