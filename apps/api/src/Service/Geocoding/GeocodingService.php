<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GeocodingService implements GeocodingServiceInterface
{
    private const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/reverse';
    private const RATE_LIMIT_SECONDS = 1;
    private static ?int $lastRequestTime = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Resolve coordinates to municipality and province.
     *
     * @return array{municipality: string, province: string}
     */
    public function resolve(float $lat, float $lng): array
    {
        $this->respectRateLimit();

        try {
            $response = $this->httpClient->request('GET', self::NOMINATIM_URL, [
                'query' => [
                    'lat' => $lat,
                    'lon' => $lng,
                    'format' => 'json',
                    'addressdetails' => 1,
                    'zoom' => 10,
                    'accept-language' => 'gl',
                ],
                'headers' => [
                    'User-Agent' => 'LumeGalicia/1.0 (wildfire-monitoring; contacto@lumegalicia.gal)',
                ],
                'timeout' => 5,
            ]);

            $data = $response->toArray();
            $address = $data['address'] ?? [];

            $municipality = $address['municipality']
                ?? $address['city']
                ?? $address['town']
                ?? $address['village']
                ?? $address['county']
                ?? '';

            $province = $address['state']
                ?? $address['province']
                ?? $address['region']
                ?? '';

            $this->logger?->debug('GeocodingService: resolved {lat},{lng} → {municipality}, {province}', [
                'lat' => $lat,
                'lng' => $lng,
                'municipality' => $municipality,
                'province' => $province,
            ]);

            return ['municipality' => $municipality, 'province' => $province];
        } catch (\Throwable $e) {
            $this->logger?->warning('GeocodingService: Nominatim failed: {message}', [
                'message' => $e->getMessage(),
            ]);

            return ['municipality' => '', 'province' => ''];
        } finally {
            self::$lastRequestTime = hrtime(true);
        }
    }

    private function respectRateLimit(): void
    {
        if (null !== self::$lastRequestTime) {
            $deadline = self::$lastRequestTime + self::RATE_LIMIT_SECONDS * 1_000_000_000;
            while (($remaining = $deadline - hrtime(true)) > 0) {
                usleep((int) ceil($remaining / 1000));
            }
        }
    }
}
