<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Doctrine\DBAL\Connection;

final readonly class MunicipalBoundaryImporter
{
    public const SOURCE = 'IET-IDEG-2026-02';
    public const EXPECTED_COUNT = 313;
    private const PROVINCES = ['15' => 'A Coruña', '27' => 'Lugo', '32' => 'Ourense', '36' => 'Pontevedra'];
    private const PROVINCE_COUNTS = ['15' => 93, '27' => 67, '32' => 92, '36' => 61];

    public function __construct(private Connection $connection)
    {
    }

    public function import(string $file, string $sha256): int
    {
        if (!is_readable($file) || !is_file($file) || filesize($file) > 25_000_000
            || 1 !== preg_match('/^[a-f0-9]{64}$/D', $sha256)) {
            throw new \InvalidArgumentException('Local boundary file or SHA-256 is invalid.');
        }
        $contents = file_get_contents($file, false, null, 0, 25_000_001);
        if (false === $contents || strlen($contents) > 25_000_000 || !hash_equals($sha256, hash('sha256', $contents))) {
            throw new \InvalidArgumentException('Cannot read local boundary file.');
        }
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || 'FeatureCollection' !== ($data['type'] ?? null) || !is_array($data['features'] ?? null) || self::EXPECTED_COUNT !== count($data['features'])) {
            throw new \InvalidArgumentException('Expected exactly 313 Galician municipal features.');
        }
        $features = [];
        $counts = array_fill_keys(array_keys(self::PROVINCES), 0);
        foreach ($data['features'] as $feature) {
            if (!is_array($feature) || 'Feature' !== ($feature['type'] ?? null) || !is_array($feature['properties'] ?? null) || !is_array($feature['geometry'] ?? null)) {
                throw new \InvalidArgumentException('Invalid municipal feature.');
            }
            $props = $feature['properties'];
            $code = $props['CODCONC'] ?? null;
            $name = $props['CONCELLO'] ?? null;
            $province = $props['PROVINCIA'] ?? null;
            if ((!is_int($code) && !is_string($code)) || 1 !== preg_match('/^(15|27|32|36)[0-9]{3}$/D', (string) $code)
                || !is_string($name) || '' === trim($name) || mb_strlen($name) > 150
                || !is_string($province) || self::PROVINCES[substr((string) $code, 0, 2)] !== $province
                || isset($features[(string) $code]) || !in_array($feature['geometry']['type'] ?? null, ['Polygon', 'MultiPolygon'], true)) {
                throw new \InvalidArgumentException('Invalid or duplicate municipal code, name, province or geometry.');
            }
            ++$counts[substr((string) $code, 0, 2)];
            $features[(string) $code] = ['name' => $name, 'province' => $province, 'geometry' => json_encode($feature['geometry'], JSON_THROW_ON_ERROR)];
        }

        if (self::PROVINCE_COUNTS !== $counts) {
            throw new \InvalidArgumentException('Dataset does not contain the expected municipal totals by province.');
        }

        return $this->connection->transactional(function () use ($features, $sha256): int {
            $this->connection->executeStatement('DELETE FROM municipal_boundaries');
            foreach ($features as $code => $feature) {
                $this->connection->executeStatement(<<<'SQL'
                    INSERT INTO municipal_boundaries (code, name, province, source_version, boundary)
                    VALUES (:code, :name, :province, :version, ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(:geometry),4326)))
                    SQL, ['code' => (string) $code, 'name' => $feature['name'], 'province' => $feature['province'], 'version' => self::SOURCE.':'.$sha256, 'geometry' => $feature['geometry']]);
            }
            $invalidExtent = $this->connection->fetchOne('SELECT COUNT(*) FROM municipal_boundaries WHERE NOT ST_CoveredBy(boundary, ST_MakeEnvelope(-9.5, 41, -6.5, 44, 4326))');
            if (0 !== (int) $invalidExtent) {
                throw new \InvalidArgumentException('Municipal geometry outside supported bounds.');
            }

            return count($features);
        });
    }
}
