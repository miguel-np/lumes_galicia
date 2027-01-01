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
     * @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float}|null
     */
    public function getCurrentConditions(float $lat, float $lng): ?array
    {
        if ('' === $this->meteoGaliciaApiKey || !is_finite($lat) || !is_finite($lng) || abs($lat) > 90 || abs($lng) > 180 || !$this->circuitBreaker->isAvailable()) {
            return null;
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
                'max_duration' => 15,
                'max_redirects' => 0,
            ]);

            $weather = $this->parseForecastResponse($response->toArray());
            if (null === $weather) {
                throw new \UnexpectedValueException('Incomplete forecast.');
            }
            $this->circuitBreaker->recordSuccess();

            return $weather;
        } catch (\Throwable) {
            $this->circuitBreaker->recordFailure();
            $this->logger?->warning('MeteoGalicia request or forecast validation failed.');

            return null;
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
            if (null === $weather) {
                continue;
            }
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
     * @return array{temperature: float, humidity: float, windSpeed: float, windDirection: float, precipitation: float}|null
     */
    private function parseForecastResponse(array $data): ?array
    {
        $forecast = $data['forecast'] ?? $data['prediction'] ?? null;
        if (!is_array($forecast)) {
            return null;
        }
        $today = $forecast['day1'] ?? $forecast[0] ?? null;
        if (!is_array($today)) {
            return null;
        }

        $values = [
            'temperature' => $today['temperature'] ?? $today['temp'] ?? $today['t'] ?? null,
            'humidity' => $today['humidity'] ?? $today['hum'] ?? $today['h'] ?? null,
            'windSpeed' => $today['windSpeed'] ?? $today['wind'] ?? $today['w'] ?? null,
            'windDirection' => $today['windDirection'] ?? $today['dir'] ?? null,
            'precipitation' => $today['precipitation'] ?? $today['precip'] ?? $today['p'] ?? null,
        ];
        foreach ($values as $value) {
            if (!is_numeric($value) || !is_finite((float) $value)) {
                return null;
            }
        }
        $temperature = (float) $values['temperature'];
        $humidity = (float) $values['humidity'];
        $windSpeed = (float) $values['windSpeed'];
        $windDirection = (float) $values['windDirection'];
        $precipitation = (float) $values['precipitation'];
        if ($temperature < -80 || $temperature > 70 || $humidity < 0 || $humidity > 100
            || $windSpeed < 0 || $windSpeed > 300 || $windDirection < 0 || $windDirection > 360
            || $precipitation < 0 || $precipitation > 1000) {
            return null;
        }

        return ['temperature' => $temperature, 'humidity' => $humidity, 'windSpeed' => $windSpeed, 'windDirection' => $windDirection, 'precipitation' => $precipitation];
    }
}
