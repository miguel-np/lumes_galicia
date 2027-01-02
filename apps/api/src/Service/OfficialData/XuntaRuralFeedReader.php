<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fixed-source retrieval. No article downloads or incident claims.
 *
 * @phpstan-import-type Candidate from XuntaRuralFeedContract
 *
 * @phpstan-type ReadResult array{coverage:'limited_recent_news',item_count:int,sha256:string,earliest_published_at:string,latest_published_at:string,candidates:list<Candidate>,source_url:string,retrieved_at:string}
 */
final readonly class XuntaRuralFeedReader
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private XuntaRuralFeedContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
        #[Autowire('%env(bool:XUNTA_RURAL_SYNC_ENABLED)%')]
        private bool $scheduledEnabled = false,
    ) {
    }

    /** @return ReadResult */
    public function read(): array
    {
        return $this->readDocument()['result'];
    }

    /** @return array{result:ReadResult,raw:string} */
    public function readDocument(): array
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Official source validation is local only.');
        }

        return $this->fetch();
    }

    /** @return ReadResult */
    public function readScheduled(): array
    {
        if (!$this->scheduledEnabled) {
            throw new \LogicException('Scheduled Xunta refresh is disabled.');
        }

        return $this->fetch()['result'];
    }

    /** @return array{result:ReadResult,raw:string} */
    private function fetch(): array
    {
        try {
            $response = $this->httpClient->request('GET', XuntaRuralFeedContract::SOURCE_URL, [
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 0,
                'verify_host' => true,
                'verify_peer' => true,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > XuntaRuralFeedContract::MAX_BYTES || $size > XuntaRuralFeedContract::MAX_BYTES) {
                        throw new \UnexpectedValueException('Xunta response too large.');
                    }
                },
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \UnexpectedValueException('Xunta source unavailable.');
            }
            $types = $response->getHeaders(false)['content-type'] ?? [];
            if (1 !== \count($types) || 1 !== preg_match('/\Aapplication\/rss\+xml\s*;\s*charset\s*=\s*UTF-8\z/i', $types[0])) {
                throw new \UnexpectedValueException('Unexpected Xunta document type or encoding.');
            }
            $raw = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            throw new \UnexpectedValueException('Xunta source unavailable.');
        }
        $retrievedAt = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));

        return [
            'result' => $this->contract->decode($raw, $retrievedAt) + [
                'source_url' => XuntaRuralFeedContract::SOURCE_URL,
                'retrieved_at' => $retrievedAt->format(\DATE_ATOM),
            ],
            'raw' => $raw,
        ];
    }
}
