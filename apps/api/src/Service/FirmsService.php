<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\MunicipalityRiskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class FirmsService implements FirmsServiceInterface
{
    private const string FIRMS_BASE_URL = 'https://firms.modaps.eosdis.nasa.gov/api/area';

    // FIRMS area API expects west,south,east,north.
    private const string GALICIA_BBOX = '-9.5,41.0,-6.5,44.0';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CircuitBreakerInterface $circuitBreaker,
        private MunicipalityRiskRepository $riskRepository,
        private EntityManagerInterface $entityManager,
        private string $firmsApiKey = '',
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Fetch active fire detections for Galicia from NASA FIRMS.
     * Returns raw array of fire events.
     *
     * @return list<array{latitude: float, longitude: float, satellite: string, confidence: string, ...<string, string|float>}>
     */
    public function fetchActiveFires(int $daysBack = 1): array
    {
        if ('' === $this->firmsApiKey || !$this->circuitBreaker->isAvailable()) {
            $this->logger?->info('FirmsService: skipping FIRMS fetch (no API key or circuit open)');

            return [];
        }

        try {
            $url = \sprintf(
                '%s/csv/%s/VIIRS_NOAA20_NRT/%s/%d',
                self::FIRMS_BASE_URL,
                $this->firmsApiKey,
                self::GALICIA_BBOX,
                $daysBack,
            );

            $response = $this->httpClient->request('GET', $url, ['timeout' => 15]);
            $content = $response->getContent();

            $this->circuitBreaker->recordSuccess();

            return $this->parseCsv($content);
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure();
            $this->logger?->warning('FirmsService: FIRMS API failed: {message}', [
                'message' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Update municipality risk scores based on active fire detections.
     * Groups fires by approximate municipality location and updates counts.
     *
     * @return int Number of municipalities updated
     */
    public function updateMunicipalityRisksFromFirms(): int
    {
        $fires = $this->fetchActiveFires();
        $updated = 0;

        if (empty($fires)) {
            return $updated;
        }

        $municipalityCounts = [];
        foreach ($fires as $fire) {
            $lat = $fire['latitude'];
            $lng = $fire['longitude'];

            $municipality = $this->riskRepository->findContainingMunicipality($lat, $lng);
            if (null !== $municipality) {
                $code = $municipality->getMunicipalityCode();
                $municipalityCounts[$code] = ($municipalityCounts[$code] ?? 0) + 1;
            }
        }

        foreach ($municipalityCounts as $code => $count) {
            $risk = $this->riskRepository->findByCode($code);
            if (null !== $risk) {
                $risk->setFireHistoryScore(min(1.0, $count / 50));
                $risk->setLastUpdated(new \DateTimeImmutable());
                $this->entityManager->persist($risk);
                ++$updated;
            }
        }

        $this->entityManager->flush();

        $this->logger?->info('FirmsService: mapped {count} FIRMS detections to {updated} municipalities', [
            'count' => \count($fires),
            'updated' => $updated,
        ]);

        return $updated;
    }

    /**
     * Get summary statistics from FIRMS data.
     *
     * @return array{total_fires: int, high_confidence: int, satellites: array<string, int>}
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
        ];
    }

    /**
     * Parse FIRMS CSV response into structured, validated detections.
     *
     * @return list<array{latitude: float, longitude: float, satellite: string, confidence: string, ...<string, string|float>}>
     */
    private function parseCsv(string $csv): array
    {
        $lines = explode("\n", trim($csv));
        if (count($lines) < 2) {
            return [];
        }
        $headers = array_map(static fn (?string $value): string => trim($value ?? ''), str_getcsv($lines[0], escape: ''));
        if (count(array_unique($headers)) !== count($headers) || in_array('', $headers, true)) {
            throw new \UnexpectedValueException('Invalid FIRMS CSV header');
        }
        $fires = [];
        foreach (array_slice($lines, 1) as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $values = str_getcsv(trim($line), escape: '');
            if (count($values) !== count($headers)) {
                continue;
            }
            $row = array_combine($headers, $values);
            $lat = $row['latitude'] ?? null;
            $lng = $row['longitude'] ?? null;
            $satellite = $row['satellite'] ?? null;
            $confidence = $row['confidence'] ?? null;
            if (!is_numeric($lat) || !is_numeric($lng) || !is_string($satellite) || '' === trim($satellite) || !is_string($confidence)) {
                continue;
            }
            $latitude = (float) $lat;
            $longitude = (float) $lng;
            if (!is_finite($latitude) || !is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                continue;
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
            $fires[] = $fire;
        }

        return $fires;
    }
}
