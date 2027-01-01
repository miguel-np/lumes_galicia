<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Explicit local-only retrieval of one reviewed official archive URL.
 *
 * @phpstan-import-type ArchivedNotice from XuntaArchivedNoticeContract
 * @phpstan-import-type MultiResult from XuntaArchivedMultiNoticeContract
 */
final readonly class XuntaArchivedNoticeReader
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private XuntaArchivedNoticeContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private ClockInterface $clock = new NativeClock('UTC'),
        private XuntaArchivedMultiNoticeContract $multi = new XuntaArchivedMultiNoticeContract(new OfficialNoticeClock()),
    ) {
    }

    /** @return ArchivedNotice */
    public function read(string $url): array
    {
        return $this->readDocument($url)['result'];
    }

    /** @return array{result:ArchivedNotice,raw:string} */
    public function readDocument(string $url): array
    {
        $raw = $this->fetch($url);

        return ['result' => $this->contract->decode($raw, $url, $this->clock->now()), 'raw' => $raw];
    }

    /** @return MultiResult */
    public function inspectMulti(string $url): array
    {
        return $this->inspectMultiDocument($url)['result'];
    }

    /** @return array{result:MultiResult,raw:string} */
    public function inspectMultiDocument(string $url): array
    {
        $raw = $this->fetch($url);

        return ['result' => $this->multi->decode($raw, $url, $this->clock->now()), 'raw' => $raw];
    }

    private function fetch(string $url): string
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Official source validation is local only.');
        }
        XuntaRuralFeedContract::noticeId($url);

        try {
            $response = $this->httpClient->request('GET', $url, [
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
            if (1 !== \count($types) || 1 !== preg_match('/\Atext\/html\s*;\s*charset\s*=\s*UTF-8\z/i', $types[0])) {
                throw new \UnexpectedValueException('Unexpected Xunta document type or encoding.');
            }
            $raw = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            throw new \UnexpectedValueException('Xunta source unavailable.');
        }

        return $raw;
    }
}
