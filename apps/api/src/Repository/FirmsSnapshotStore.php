<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\FirmsService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-type Detection array{detection_id:string, observed_at:string, satellite:string, confidence:string, latitude:float, longitude:float, frp:float, acq_date:string, acq_time:string}
 * @phpstan-type LastKnown array{fetched_at:string,latest_detection_at:?string,count:int}
 * @phpstan-type SnapshotView array{status:string,source:string,area_bbox:string,fetched_at:?string,latest_detection_at:?string,count:?int,fires:list<Detection>,last_known:?LastKnown}
 */
final readonly class FirmsSnapshotStore
{
    public const int SNAPSHOT_MAX_AGE_SECONDS = 1800;

    public function __construct(private Connection $connection)
    {
    }

    /** @param list<array<string,mixed>> $fires */
    public function recordSuccess(int $daysBack, \DateTimeImmutable $attemptAt, \DateTimeImmutable $fetchedAt, array $fires): bool
    {
        if ($fetchedAt < $attemptAt) {
            throw new \InvalidArgumentException('FIRMS retrieval timestamp precedes the attempt.');
        }
        $scope = $this->scope($daysBack);
        $detections = $this->normalize($fires);
        foreach ($detections as $detection) {
            $observed = new \DateTimeImmutable($detection['observed_at']);
            if ($observed < $fetchedAt->modify(sprintf('-%d hours', $daysBack * 24 + 3)) || $observed > $fetchedAt->modify('+5 minutes')) {
                throw new \UnexpectedValueException('FIRMS detection is outside the retrieval window.');
            }
        }
        $latest = [] === $detections ? null : max(array_column($detections, 'observed_at'));
        $payload = json_encode($detections, JSON_THROW_ON_ERROR);
        if (\strlen($payload) > 2_097_152) {
            throw new \UnexpectedValueException('FIRMS snapshot exceeds storage limit.');
        }

        return $this->connection->transactional(function () use ($scope, $daysBack, $attemptAt, $fetchedAt, $detections, $latest, $payload): bool {
            if (!$this->claimAttempt($scope, $daysBack, $attemptAt)) {
                return false;
            }
            $this->upsertDetections($detections, $fetchedAt);
            $this->connection->executeStatement(
                'UPDATE firms_source_snapshots SET last_attempt_at = ?, attempt_status = ?, fetched_at = ?, latest_detection_at = ?, detections = CAST(? AS jsonb) WHERE scope_id = ?',
                [$this->timestamp($attemptAt), [] === $detections ? 'empty' : 'available', $this->timestamp($fetchedAt), $latest, $payload, $scope],
            );

            return true;
        });
    }

    public function recordFailure(int $daysBack, \DateTimeImmutable $attemptAt, string $state): bool
    {
        if (!in_array($state, ['unavailable', 'stale'], true)) {
            throw new \InvalidArgumentException('Invalid FIRMS attempt status.');
        }
        $scope = $this->scope($daysBack);

        return $this->connection->transactional(function () use ($scope, $daysBack, $attemptAt, $state): bool {
            if (!$this->claimAttempt($scope, $daysBack, $attemptAt)) {
                return false;
            }
            $this->connection->executeStatement('UPDATE firms_source_snapshots SET last_attempt_at = ?, attempt_status = ? WHERE scope_id = ?', [$this->timestamp($attemptAt), $state, $scope]);

            return true;
        });
    }

    /** @return SnapshotView */
    public function view(int $daysBack, \DateTimeImmutable $now): array
    {
        $row = $this->connection->fetchAssociative('SELECT attempt_status, fetched_at, latest_detection_at, detections FROM firms_source_snapshots WHERE scope_id = ?', [$this->scope($daysBack)]);
        $base = $this->unavailableView();
        if (false === $row) {
            return $base;
        }
        $status = $row['attempt_status'];
        if (!is_string($status) || !in_array($status, ['available', 'empty', 'stale', 'unavailable'], true)) {
            throw new \UnexpectedValueException('Invalid stored FIRMS attempt state.');
        }
        $base['status'] = $status;
        if (null === $row['fetched_at']) {
            return $base;
        }
        if (!is_string($row['fetched_at']) || !is_string($row['detections'])) {
            throw new \UnexpectedValueException('Invalid stored FIRMS snapshot.');
        }
        $fetched = new \DateTimeImmutable($row['fetched_at']);
        $latest = null === $row['latest_detection_at'] ? null : new \DateTimeImmutable((string) $row['latest_detection_at']);
        $payload = json_decode($row['detections'], true, 512, JSON_THROW_ON_ERROR);
        if (!\is_array($payload) || !array_is_list($payload)) {
            throw new \UnexpectedValueException('Invalid stored FIRMS detections.');
        }
        $detections = $this->normalize($payload);
        $age = $now->getTimestamp() - $fetched->getTimestamp();
        $observationsStale = null !== $latest && ($latest < $now->modify(sprintf('-%d hours', $daysBack * 24 + 3)) || $latest > $now->modify('+5 minutes'));
        if (in_array($status, ['available', 'empty'], true) && ($age < 0 || $age > self::SNAPSHOT_MAX_AGE_SECONDS || $observationsStale)) {
            $status = 'stale';
        }
        if (in_array($status, ['available', 'empty'], true)) {
            $base['status'] = [] === $detections ? 'empty' : 'available';
            $base['fetched_at'] = $this->utc($fetched);
            $base['latest_detection_at'] = null === $latest ? null : $this->utc($latest);
            $base['count'] = \count($detections);
            $base['fires'] = $detections;

            return $base;
        }
        $base['status'] = $status;
        $base['last_known'] = [
            'fetched_at' => $this->utc($fetched),
            'latest_detection_at' => null === $latest ? null : $this->utc($latest),
            'count' => \count($detections),
        ];

        return $base;
    }

    /** @return SnapshotView */
    public function unavailableView(): array
    {
        return [
            'status' => 'unavailable',
            'source' => FirmsService::SOURCE,
            'area_bbox' => FirmsService::GALICIA_BBOX,
            'fetched_at' => null,
            'latest_detection_at' => null,
            'count' => null,
            'fires' => [],
            'last_known' => null,
        ];
    }

    /** @return array{observations:list<Detection>,truncated:bool} */
    public function nearbyHistory(float $latitude, float $longitude, \DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT detection_id, satellite, confidence, latitude, longitude, frp,
                   to_char(observed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"+00:00"') AS observed_at
            FROM fire_detections
            WHERE source = ? AND observed_at BETWEEN ? AND ?
              AND ST_DWithin(position, ST_SetSRID(ST_MakePoint(?,?),4326)::geography, 15000)
            ORDER BY observed_at DESC, detection_id ASC
            LIMIT 101
            SQL, [FirmsService::SOURCE, $this->timestamp($now->sub(new \DateInterval('PT72H'))), $this->timestamp($now), $longitude, $latitude]);
        $observations = $this->normalize(array_slice($rows, 0, 100));
        usort($observations, static fn (array $a, array $b): int => ($b['observed_at'] <=> $a['observed_at']) ?: ($a['detection_id'] <=> $b['detection_id']));

        return ['observations' => $observations, 'truncated' => \count($rows) > 100];
    }

    /**
     * Internal correlation of evidence only; this does not establish a confirmed incident.
     *
     * @return list<array<string,mixed>>
     */
    public function findNearReport(string $reportId, int $radiusMeters, int $maxSeconds): array
    {
        if (!Uuid::isValid($reportId) || $radiusMeters < 1 || $radiusMeters > 100_000 || $maxSeconds < 1 || $maxSeconds > 604_800) {
            throw new \InvalidArgumentException('Invalid FIRMS correlation bounds.');
        }

        return $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT d.detection_id, d.source, d.satellite, d.observed_at, d.latitude, d.longitude, d.frp, d.confidence,
                   ST_Distance(d.position, ST_SetSRID(ST_MakePoint(r.reported_longitude,r.reported_latitude),4326)::geography) AS distance_m
            FROM citizen_reports r JOIN fire_detections d
              ON ST_DWithin(d.position, ST_SetSRID(ST_MakePoint(r.reported_longitude,r.reported_latitude),4326)::geography, ?)
            WHERE r.id = CAST(? AS uuid) AND ABS(EXTRACT(EPOCH FROM (d.observed_at - r.created_at))) <= ?
            ORDER BY distance_m ASC, d.observed_at DESC, d.detection_id ASC LIMIT 100
            SQL, [$radiusMeters, $reportId, $maxSeconds]);
    }

    private function scope(int $daysBack): string
    {
        if ($daysBack < 1 || $daysBack > 5) {
            throw new \InvalidArgumentException('Invalid FIRMS area range.');
        }

        return hash('sha256', FirmsService::SOURCE.'|'.FirmsService::GALICIA_BBOX.'|'.$daysBack);
    }

    private function claimAttempt(string $scope, int $daysBack, \DateTimeImmutable $attemptAt): bool
    {
        $this->connection->executeStatement("INSERT INTO firms_source_snapshots (scope_id, source, area_bbox, days_back, attempt_status) VALUES (?, ?, ?, ?, 'unavailable') ON CONFLICT (scope_id) DO NOTHING", [$scope, FirmsService::SOURCE, FirmsService::GALICIA_BBOX, $daysBack]);
        $row = $this->connection->fetchAssociative('SELECT last_attempt_at FROM firms_source_snapshots WHERE scope_id = ? FOR UPDATE', [$scope]);
        if (false === $row) {
            throw new \RuntimeException('FIRMS snapshot scope could not be locked.');
        }

        return null === $row['last_attempt_at'] || $attemptAt > new \DateTimeImmutable((string) $row['last_attempt_at']);
    }

    /**
     * @param array<mixed> $fires
     *
     * @return list<Detection>
     */
    private function normalize(array $fires): array
    {
        $normalized = [];
        foreach ($fires as $fire) {
            if (!\is_array($fire) || !isset($fire['detection_id'], $fire['observed_at'], $fire['satellite'], $fire['confidence'], $fire['latitude'], $fire['longitude'], $fire['frp'])
                || !is_string($fire['detection_id']) || !is_string($fire['observed_at']) || !is_string($fire['satellite']) || !is_string($fire['confidence'])
                || !is_numeric($fire['latitude']) || !is_numeric($fire['longitude']) || !is_numeric($fire['frp'])) {
                throw new \UnexpectedValueException('Invalid persisted FIRMS detection fields.');
            }
            $lat = (float) $fire['latitude'];
            $lng = (float) $fire['longitude'];
            $frp = (float) $fire['frp'];
            $satellite = $fire['satellite'];
            $observed = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP', $fire['observed_at']);
            if (false === $observed || $observed->format(DATE_ATOM) !== $fire['observed_at']) {
                throw new \UnexpectedValueException('Invalid FIRMS observation timestamp.');
            }
            $observed = $observed->setTimezone(new \DateTimeZone('UTC'));
            $identity = hash('sha256', sprintf('%s|%s|%s|%.6F|%.6F', FirmsService::SOURCE, $satellite, $observed->format(DATE_ATOM), $lat, $lng));
            if (!is_finite($lat) || !is_finite($lng) || !is_finite($frp) || $lat < 41.0 || $lat > 44.0 || $lng < -9.5 || $lng > -6.5 || $frp < 0
                || 'NOAA-20' !== $satellite || !in_array($fire['confidence'], ['l', 'n', 'h'], true) || !hash_equals($identity, $fire['detection_id'])) {
                throw new \UnexpectedValueException('Invalid persisted FIRMS detection identity.');
            }
            if (isset($normalized[$identity]) && ($normalized[$identity]['confidence'] !== $fire['confidence'] || $normalized[$identity]['frp'] !== $frp)) {
                throw new \UnexpectedValueException('Conflicting duplicate FIRMS detection.');
            }
            $normalized[$identity] ??= [
                'detection_id' => $identity, 'observed_at' => $observed->format(DATE_ATOM),
                'satellite' => $satellite, 'confidence' => $fire['confidence'], 'latitude' => $lat, 'longitude' => $lng,
                'frp' => $frp, 'acq_date' => $observed->format('Y-m-d'), 'acq_time' => $observed->format('Hi'),
            ];
        }
        ksort($normalized);

        return array_values($normalized);
    }

    /** @param list<Detection> $detections */
    private function upsertDetections(array $detections, \DateTimeImmutable $fetchedAt): void
    {
        $seen = $this->timestamp($fetchedAt);
        foreach (array_chunk($detections, 200) as $chunk) {
            $values = [];
            $parameters = [];
            foreach ($chunk as $detection) {
                $values[] = '(?, ?, ?, ?, ?, ?, ?, ?, ST_SetSRID(ST_MakePoint(?,?),4326)::geography, ?, ?)';
                array_push($parameters, $detection['detection_id'], FirmsService::SOURCE, $detection['satellite'], $detection['observed_at'], $detection['latitude'], $detection['longitude'], $detection['frp'], $detection['confidence'], $detection['longitude'], $detection['latitude'], $seen, $seen);
            }
            $this->connection->executeStatement('INSERT INTO fire_detections (detection_id, source, satellite, observed_at, latitude, longitude, frp, confidence, position, first_seen_at, last_seen_at) VALUES '.implode(',', $values).'
                ON CONFLICT (detection_id) DO UPDATE SET
                    first_seen_at = LEAST(fire_detections.first_seen_at, EXCLUDED.first_seen_at),
                    frp = CASE WHEN EXCLUDED.last_seen_at >= fire_detections.last_seen_at THEN EXCLUDED.frp ELSE fire_detections.frp END,
                    confidence = CASE WHEN EXCLUDED.last_seen_at >= fire_detections.last_seen_at THEN EXCLUDED.confidence ELSE fire_detections.confidence END,
                    last_seen_at = GREATEST(fire_detections.last_seen_at, EXCLUDED.last_seen_at)', $parameters);
        }
    }

    private function utc(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM);
    }

    private function timestamp(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');
    }
}
