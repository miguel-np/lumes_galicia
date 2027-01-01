<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

final readonly class GeocodingService implements GeocodingServiceInterface
{
    private const UNKNOWN = ['municipality' => '', 'province' => '', 'source_version' => null];

    public function __construct(private Connection $connection, private ?LoggerInterface $logger = null)
    {
    }

    public function resolve(float $lat, float $lng): array
    {
        if (!is_finite($lat) || !is_finite($lng) || $lat < 41 || $lat > 44 || $lng < -9.5 || $lng > -6.5) {
            return self::UNKNOWN;
        }

        try {
            // Search the local GiST index. Do not assign a municipality on or near a
            // boundary, or when more than one source polygon contains the point.
            $rows = $this->connection->fetchAllAssociative(<<<'SQL'
                WITH point AS (SELECT ST_SetSRID(ST_MakePoint(:lng, :lat), 4326) AS geom)
                SELECT name, province, source_version,
                       ST_DWithin(ST_Boundary(boundary)::geography, point.geom::geography, 40) AS uncertain
                FROM municipal_boundaries, point
                WHERE ST_Covers(boundary, point.geom)
                LIMIT 2
                SQL, ['lat' => $lat, 'lng' => $lng]);
            if (1 !== count($rows) || !in_array($rows[0]['uncertain'], [false, 0, '0', 'f', 'false'], true) || !is_string($rows[0]['name']) || !is_string($rows[0]['province']) || !is_string($rows[0]['source_version'])) {
                return self::UNKNOWN;
            }

            return ['municipality' => $rows[0]['name'], 'province' => $rows[0]['province'], 'source_version' => $rows[0]['source_version']];
        } catch (\Throwable) {
            $this->logger?->warning('Local municipality lookup unavailable.');

            return self::UNKNOWN;
        }
    }
}
