<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\MunicipalityRiskRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function count;
use function explode;
use function is_numeric;
use function sprintf;
use function str_getcsv;
use function trim;

final readonly class FirmsService implements FirmsServiceInterface
{
    private const string FIRMS_BASE_URL = 'https://firms.modaps.eosdis.nasa.gov/api/area';

    // Galicia bounding box: [south, west, north, east] = [41.0, -9.5, 44.0, -6.5]
    private const string GALICIA_BBOX = '41.0,-9.5,44.0,-6.5';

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
     * @return list<array{latitude: float, longitude: float, brightness: float, scan_track: float, acq_date: string, acq_time: string, satellite: string, confidence: string, version: string, bright_t31: float, frp: float, daynight: string}>
     */
    public function fetchActiveFires(int $daysBack = 1): array
    {
        if ($this->firmsApiKey === '' || !$this->circuitBreaker->isAvailable()) {
            $this->logger?->info('FirmsService: skipping FIRMS fetch (no API key or circuit open)');

            return [];
        }

        try {
            $url = sprintf(
                '%s/csv/%s/VIIRS_NOAA20_NRT/%s/%d',
                self::FIRMS_BASE_URL,
                $this->firmsApiKey,
                self::GALICIA_BBOX,
                $daysBack
            );

            $response = $this->httpClient->request('GET', $url, ['timeout' => 15]);
            $content  = $response->getContent();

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
        $fires   = $this->fetchActiveFires();
        $updated = 0;

        if (empty($fires)) {
            return $updated;
        }

        $municipalityCounts = [];
        foreach ($fires as $fire) {
            $lat = (float) ($fire['latitude'] ?? 0);
            $lng = (float) ($fire['longitude'] ?? 0);

            $municipality = $this->riskRepository->findContainingMunicipality($lat, $lng);
            if ($municipality !== null) {
                $code = $municipality->getMunicipalityCode();
                $municipalityCounts[$code] = ($municipalityCounts[$code] ?? 0) + 1;
            }
        }

        foreach ($municipalityCounts as $code => $count) {
            $risk = $this->riskRepository->findByCode($code);
            if ($risk !== null) {
                $risk->setFireHistoryScore(min(1.0, $count / 50));
                $risk->setLastUpdated(new DateTimeImmutable());
                $this->entityManager->persist($risk);
                $updated++;
            }
        }

        $this->entityManager->flush();

        $this->logger?->info('FirmsService: mapped {count} FIRMS detections to {updated} municipalities', [
            'count'   => count($fires),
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
        $fires          = $this->fetchActiveFires($daysBack);
        $highConfidence = 0;
        $satellites     = [];

        foreach ($fires as $fire) {
            if (($fire['confidence'] ?? '') === 'h') {
                $highConfidence++;
            }
            $sat = $fire['satellite'] ?? 'unknown';
            $satellites[$sat] = ($satellites[$sat] ?? 0) + 1;
        }

        return [
            'total_fires'     => count($fires),
            'high_confidence' => $highConfidence,
            'satellites'       => $satellites,
        ];
    }

    /**
     * Parse FIRMS CSV response into structured array.
     *
     * @return list<array<string, mixed>>
     */
    private function parseCsv(string $csv): array
    {
        $lines = explode("\n", trim($csv));

        if (count($lines) < 2) {
            return [];
        }

        $headers = str_getcsv($lines[0]);
        $fires   = [];

        for ($i = 1, $iMax = count($lines); $i < $iMax; $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }

            $values = str_getcsv($line);
            $fire   = [];
            foreach ($headers as $idx => $header) {
                $value = $values[$idx] ?? '';
                $fire[trim($header)] = is_numeric($value) ? (float) $value : $value;
            }
            $fires[] = $fire;
        }

        return $fires;
    }
}
