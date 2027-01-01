<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\MunicipalityRiskRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class MeteoGaliciaService implements MeteoGaliciaServiceInterface
{
    private const string API_BASE_URL = 'https://servizos.meteogalicia.gal/apiv4';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CircuitBreakerInterface $circuitBreaker,
        private MunicipalityRiskRepository $riskRepository,
        private string $meteoGaliciaApiKey = '',
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Fetch current weather conditions for a specific location.
     *
     * @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float}
     */
    public function getCurrentConditions(float $lat, float $lng): array
    {
        if ('' === $this->meteoGaliciaApiKey || !$this->circuitBreaker->isAvailable()) {
            return $this->getDefaultConditions();
        }

        try {
            $url = sprintf('%s/getNumericForecastInfo', self::API_BASE_URL);
            $response = $this->httpClient->request('GET', $url, [
                'query' => [
                    'coords' => sprintf('%.4f,%.4f', $lat, $lng),
                    'API_KEY' => $this->meteoGaliciaApiKey,
                    'format' => 'json',
                ],
                'timeout' => 10,
            ]);

            $data = $response->toArray();
            $this->circuitBreaker->recordSuccess();

            return $this->parseForecastResponse($data);
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure();
            $this->logger?->warning('MeteoGaliciaService: API failed: {message}', [
                'message' => $e->getMessage(),
            ]);

            return $this->getDefaultConditions();
        }
    }

    /**
     * Update municipality risk scores with current weather data.
     * Updates the climate_score based on fire weather danger.
     */
    public function updateClimateScores(): int
    {
        $risks = $this->riskRepository->findAllOrderedByRisk();
        $updated = 0;

        foreach ($risks as $risk) {
            $coords = $this->getMunicipalityCenter($risk->getMunicipalityCode());
            if (null === $coords) {
                continue;
            }

            $weather = $this->getCurrentConditions($coords['lat'], $coords['lng']);
            $climateScore = $this->calculateFireRiskFromWeather($weather);

            $risk->setClimateScore($climateScore);
            $risk->setLastUpdated(new \DateTimeImmutable());
            $this->riskRepository->save($risk);
            ++$updated;
        }

        if ($updated > 0) {
            $this->riskRepository->flush();
        }

        $this->logger?->info('MeteoGaliciaService: updated climate scores for {count} municipalities', [
            'count' => $updated,
        ]);

        return $updated;
    }

    /**
     * Calculate fire weather risk from meteorological data.
     * Based on common Fire Weather Index (FWI) factors:
     * - High temperature → higher risk
     * - Low humidity → higher risk
     * - High wind → higher risk
     * - No precipitation → higher risk.
     */
    /** @param array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float} $weather */
    private function calculateFireRiskFromWeather(array $weather): float
    {
        $tempRisk = min(1.0, max(0.0, ($weather['temperature'] - 15) / 25));
        $humidityRisk = min(1.0, max(0.0, (60 - $weather['humidity']) / 50));
        $windRisk = min(1.0, max(0.0, $weather['windSpeed'] / 60));
        $precipRisk = $weather['precipitation'] < 1 ? 1.0 : max(0.0, 1 - $weather['precipitation'] / 10);

        $score = ($tempRisk * 0.3 + $humidityRisk * 0.3 + $windRisk * 0.25 + $precipRisk * 0.15);

        return round(min(1.0, max(0.0, $score)), 4);
    }

    /** @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float} */
    private function getDefaultConditions(): array
    {
        return [
            'temperature' => 20.0,
            'humidity' => 60.0,
            'windSpeed' => 10.0,
            'windDirection' => 0.0,
            'precipitation' => 0.0,
        ];
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function getMunicipalityCenter(string $code): ?array
    {
        $coords = [
            '15078' => ['lat' => 42.88, 'lng' => -8.54],
            '15030' => ['lat' => 43.37, 'lng' => -8.40],
            '36057' => ['lat' => 42.23, 'lng' => -8.71],
            '32054' => ['lat' => 42.34, 'lng' => -7.86],
            '27028' => ['lat' => 43.01, 'lng' => -7.56],
        ];

        return $coords[$code] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float}
     */
    private function parseForecastResponse(array $data): array
    {
        $forecast = $data['forecast'] ?? $data['prediction'] ?? [];
        $today = $forecast['day1'] ?? $forecast[0] ?? [];

        return [
            'temperature' => (float) ($today['temperature'] ?? $today['temp'] ?? $today['t'] ?? 20.0),
            'humidity' => (float) ($today['humidity'] ?? $today['hum'] ?? $today['h'] ?? 60.0),
            'windSpeed' => (float) ($today['windSpeed'] ?? $today['wind'] ?? $today['w'] ?? 10.0),
            'windDirection' => (float) ($today['windDirection'] ?? $today['dir'] ?? 0.0),
            'precipitation' => (float) ($today['precipitation'] ?? $today['precip'] ?? $today['p'] ?? 0.0),
        ];
    }
}
