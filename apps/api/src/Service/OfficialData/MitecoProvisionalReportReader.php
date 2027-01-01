<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fixed public source, explicit local read only, no automatic ingestion.
 *
 * @phpstan-type ReadResult array{coverage:'provisional_mixed_ccaa_effis',current_incident_status:'not_established',territory:'GALICIA',period_start:string,period_end:string,ccaa_advance_through:string,generated_date:string,generated_at_source:string,source_workbook:string,report_version:string,reported_sinistros:int,reported_conatos:int,reported_incendios:int,reported_forest_ha:string,reported_wooded_ha:string,reported_non_wooded_ha:string,reported_herbaceous_ha:?string,non_wooded_breakdown:'undifferentiated_non_wooded'|'differentiated',sha256:string,source_url:string,retrieved_at:string}
 */
final readonly class MitecoProvisionalReportReader
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private MitecoProvisionalReportContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /** @return ReadResult */
    public function read(): array
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Official source validation is local only.');
        }

        try {
            $response = $this->httpClient->request('GET', MitecoProvisionalReportContract::SOURCE_URL, [
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 0,
                'verify_host' => true,
                'verify_peer' => true,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > MitecoProvisionalReportContract::MAX_BYTES || $size > MitecoProvisionalReportContract::MAX_BYTES) {
                        throw new \UnexpectedValueException('MITECO response too large.');
                    }
                },
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('MITECO source unavailable.');
            }
            $types = $response->getHeaders(false)['content-type'] ?? [];
            if (1 !== \count($types) || 1 !== preg_match('/\Atext\/html\s*;\s*charset\s*=\s*UTF-8\z/i', $types[0])) {
                throw new \UnexpectedValueException('Unexpected MITECO document type or encoding.');
            }
            $raw = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            throw new \UnexpectedValueException('MITECO source unavailable.');
        }

        $retrievedAt = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));

        return $this->contract->decode($raw, $retrievedAt) + [
            'source_url' => MitecoProvisionalReportContract::SOURCE_URL,
            'retrieved_at' => $retrievedAt->format(\DATE_ATOM),
        ];
    }
}
