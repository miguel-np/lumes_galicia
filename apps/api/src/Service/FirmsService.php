<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class FirmsService implements FirmsServiceInterface
{
    private const string FIRMS_BASE_URL = 'https://firms.modaps.eosdis.nasa.gov/api/area';

    // FIRMS area API expects west,south,east,north.
    public const string SOURCE = 'VIIRS_NOAA20_NRT';
    public const string GALICIA_BBOX = '-9.5,41.0,-6.5,44.0';
    private const int MAX_CSV_BYTES = 2_097_152;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CircuitBreakerInterface $circuitBreaker,
        private string $firmsApiKey = '',
        private ?LoggerInterface $logger = null,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /**
     * Fetch active fire detections for Galicia from NASA FIRMS.
     * Returns raw array of fire events.
     *
     * @return list<array{latitude: float, longitude: float, satellite: string, confidence: string, observed_at: string, detection_id: string, frp: float, ...<string, string|float>}>
     */
    public function fetchActiveFires(int $daysBack = 1): array
    {
        if ($daysBack < 1 || $daysBack > 5) {
            throw new \InvalidArgumentException('FIRMS area range must be between 1 and 5 days.');
        }
        if ('' === $this->firmsApiKey || !$this->circuitBreaker->isAvailable()) {
            throw new FirmsUnavailableException();
        }

        try {
            $url = sprintf('%s/csv/%s/%s/%s/%d', self::FIRMS_BASE_URL, rawurlencode($this->firmsApiKey), self::SOURCE, self::GALICIA_BBOX, $daysBack);
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 15,
                'max_duration' => 20,
                'max_redirects' => 0,
                'on_progress' => static function (int $downloaded, int $size): void {
                    if ($downloaded > self::MAX_CSV_BYTES || $size > self::MAX_CSV_BYTES) {
                        throw new \RuntimeException('FIRMS response exceeds permitted size.');
                    }
                },
            ]);
            $content = $response->getContent();
            if (strlen($content) > self::MAX_CSV_BYTES) {
                throw new \UnexpectedValueException('FIRMS response exceeds permitted size.');
            }
            $fires = $this->parseCsv($content, $daysBack);
            $this->circuitBreaker->recordSuccess();

            return $fires;
        } catch (FirmsUnavailableException $e) {
            $this->circuitBreaker->recordFailure();
            $this->logger?->warning('FIRMS data outside current acquisition window');

            throw $e;
        } catch (\Throwable) {
            $this->circuitBreaker->recordFailure();
            // HTTP errors may contain the authenticated URL; never retain it in logs or in responses.
            $this->logger?->warning('FIRMS request or CSV validation failed');

            throw new FirmsUnavailableException();
        }
    }

    /**
     * Get summary statistics from FIRMS data.
     *
     * @return array{total_fires: int, high_confidence: int, satellites: array<string, int>, latest_detection_at: ?string}
     */
    public function getStatistics(int $daysBack = 1): array
    {
        $fires = $this->fetchActiveFires($daysBack);
        $highConfidence = 0;
        $satellites = [];

        foreach ($fires as $fire) {
            if ('h' === $fire['confidence']) {
                ++$highConfidence;
            }
            $sat = $fire['satellite'];
            $satellites[$sat] = ($satellites[$sat] ?? 0) + 1;
        }

        return [
            'total_fires' => \count($fires),
            'high_confidence' => $highConfidence,
            'satellites' => $satellites,
            'latest_detection_at' => [] === $fires ? null : max(array_column($fires, 'observed_at')),
        ];
    }

    /**
     * Parse FIRMS CSV response into structured, validated detections.
     *
     * @return list<array{latitude: float, longitude: float, satellite: string, confidence: string, observed_at: string, detection_id: string, frp: float, ...<string, string|float>}>
     */
    private function parseCsv(string $csv, int $daysBack = 1): array
    {
        $csv = trim($csv);
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            $csv = substr($csv, 3);
        }
        if ('' === $csv) {
            throw new \UnexpectedValueException('Missing FIRMS CSV header.');
        }
        $lines = preg_split('/\r\n|\n|\r/', $csv);
        if (false === $lines) {
            throw new \UnexpectedValueException('Invalid FIRMS CSV.');
        }
        $headers = array_map(static fn (?string $value): string => trim($value ?? ''), str_getcsv($lines[0], escape: ''));
        $required = ['latitude', 'longitude', 'satellite', 'confidence', 'acq_date', 'acq_time', 'frp'];
        if (count(array_unique($headers)) !== count($headers) || in_array('', $headers, true) || [] !== array_diff($required, $headers)) {
            throw new \UnexpectedValueException('Invalid FIRMS CSV header.');
        }
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        // Area API is near-real-time, not exact real-time. Allow three hours of ingestion delay.
        $earliest = $now->modify(sprintf('-%d hours', $daysBack * 24 + 3));
        $latest = $now->modify('+5 minutes');
        $fires = [];
        foreach (array_slice($lines, 1) as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $values = str_getcsv(trim($line), escape: '');
            if (count($values) !== count($headers)) {
                throw new \UnexpectedValueException('Invalid FIRMS CSV row.');
            }
            $row = array_combine($headers, $values);
            $lat = $row['latitude'] ?? null;
            $lng = $row['longitude'] ?? null;
            $satellite = $row['satellite'] ?? null;
            $confidence = $row['confidence'] ?? null;
            $frp = $row['frp'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng) || !is_string($satellite) || '' === trim($satellite)
                || !is_string($confidence) || !in_array($confidence, ['l', 'n', 'h'], true) || !is_numeric($frp) || !is_finite((float) $frp) || (float) $frp < 0) {
                throw new \UnexpectedValueException('Invalid FIRMS detection fields.');
            }
            if (!in_array(strtoupper(trim($satellite)), ['N20', 'NOAA-20', 'NOAA20', 'JPSS-1', 'J1'], true)) {
                throw new \UnexpectedValueException('Unexpected satellite for FIRMS source.');
            }
            $satellite = 'NOAA-20';
            $latitude = (float) $lat;
            $longitude = (float) $lng;
            if (!is_finite($latitude) || !is_finite($longitude) || $latitude < 41.0 || $latitude > 44.0 || $longitude < -9.5 || $longitude > -6.5) {
                throw new \UnexpectedValueException('FIRMS detection outside requested area.');
            }
            $date = $row['acq_date'] ?? '';
            $time = $row['acq_time'] ?? '';
            if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || 1 !== preg_match('/^\d{1,4}$/D', $time)) {
                throw new \UnexpectedValueException('Invalid FIRMS observation timestamp.');
            }
            $time = str_pad($time, 4, '0', STR_PAD_LEFT);
            $observed = \DateTimeImmutable::createFromFormat('!Y-m-d Hi', $date.' '.$time, new \DateTimeZone('UTC'));
            if (false === $observed || $date.' '.$time !== $observed->format('Y-m-d Hi') || $observed > $latest) {
                throw new \UnexpectedValueException('Invalid FIRMS observation timestamp.');
            }
            if ($observed < $earliest) {
                throw new FirmsUnavailableException('stale');
            }
            $fire = [];
            foreach ($row as $header => $value) {
                if (null === $value) {
                    continue;
                }
                $fire[$header] = in_array($header, ['acq_date', 'acq_time', 'satellite', 'confidence', 'version', 'instrument', 'daynight'], true)
                    ? $value
                    : (is_numeric($value) ? (float) $value : $value);
            }
            $fire['latitude'] = $latitude;
            $fire['longitude'] = $longitude;
            $fire['satellite'] = $satellite;
            $fire['confidence'] = $confidence;
            $fire['frp'] = (float) $frp;
            $fire['acq_time'] = $time;
            $fire['observed_at'] = $observed->format(\DATE_ATOM);
            $id = hash('sha256', sprintf('%s|%s|%s|%.6F|%.6F', self::SOURCE, $satellite, $fire['observed_at'], $latitude, $longitude));
            $fire['detection_id'] = $id;
            if (isset($fires[$id]) && ($fires[$id]['confidence'] !== $fire['confidence'] || $fires[$id]['frp'] !== $fire['frp'])) {
                throw new \UnexpectedValueException('Conflicting duplicate FIRMS detection.');
            }
            $fires[$id] ??= $fire;
        }

        return array_values($fires);
    }
}
