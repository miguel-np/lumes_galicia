<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<CitizenReport> */
class CitizenReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CitizenReport::class);
    }

    /** @return array{low:int, medium:int, high:int, critical:int} */
    public function countPublishedBySeverity(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $counts = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
        $rows = $this->createQueryBuilder('r')
            ->select('r.severityLevel AS severity, COUNT(r.id) AS count')
            ->where('r.validationStatus = :validated')
            ->andWhere('r.publishedAt >= :from AND r.publishedAt <= :to')
            ->setParameter('validated', ValidationStatus::VALIDATED)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIMETZ_IMMUTABLE)
            ->groupBy('r.severityLevel')
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $severity = $row['severity'] instanceof SeverityLevel ? $row['severity']->value : $row['severity'];
            if (isset($counts[$severity])) {
                $counts[$severity] = (int) $row['count'];
            }
        }

        return $counts;
    }

    /**
     * @return CitizenReport[]
     */
    public function findByLocation(float $latitude, float $longitude, float $radiusKm = 5.0): array
    {
        $distanceMeters = $radiusKm * 1000.0;

        return $this->createQueryBuilder('r')
            ->where('ST_DWithin(
                ST_MakePoint(r.reportedLongitude, r.reportedLatitude)::geography,
                ST_MakePoint(:longitude, :latitude)::geography,
                :distance
            ) = true')
            ->setParameter('latitude', $latitude)
            ->setParameter('longitude', $longitude)
            ->setParameter('distance', $distanceMeters)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return CitizenReport[]
     */
    public function findByStatus(ValidationStatus $status): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.validationStatus = :status')
            ->setParameter('status', $status)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Similar image candidates are evidence, not a duplicate decision. The
     * reference overload restricts comparison to preceding nearby reports.
     *
     * @return CitizenReport[]
     */
    public function findDuplicatesByPerceptualHash(
        string $perceptualHash,
        int $maxDistance = 8,
        ?CitizenReport $reference = null,
        int $radiusMeters = 1000,
        int $limit = 20,
    ): array {
        if (1 !== preg_match('/^[0-9a-f]{64}$/iD', $perceptualHash)
            || $maxDistance < 0 || $maxDistance > 256
            || $radiusMeters < 1 || $radiusMeters > 10000
            || $limit < 1 || $limit > 100) {
            return [];
        }

        $end = (null === $reference ? new \DateTimeImmutable('now') : \DateTimeImmutable::createFromInterface($reference->getCreatedAt()))
            ->setTimezone(new \DateTimeZone('UTC'));
        $start = $end->modify('-72 hours');
        $params = [
            'hash' => 'x'.strtolower($perceptualHash),
            'start' => $start->format('Y-m-d H:i:s.uP'),
            'end' => $end->format('Y-m-d H:i:s.uP'),
            'distance' => $maxDistance,
            'limit' => $limit,
        ];
        $types = ['distance' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER];
        $spatial = '';
        if (null !== $reference) {
            $lat = $reference->getReportedLatitude();
            $lng = $reference->getReportedLongitude();
            if (!is_finite($lat) || !is_finite($lng) || abs($lat) > 90 || abs($lng) > 180) {
                return [];
            }
            $params += ['id' => $reference->getId()->toRfc4122(), 'lat' => $lat, 'lng' => $lng, 'radius' => $radiusMeters];
            $types['radius'] = ParameterType::INTEGER;
            $spatial = <<<'SQL'
                AND id <> :id
                AND lower(perceptual_hash) NOT IN (repeat('0', 64), repeat('f', 64))
                AND ST_DWithin(
                    CASE WHEN reported_latitude BETWEEN -90 AND 90 AND reported_longitude BETWEEN -180 AND 180 THEN
                        ST_SetSRID(ST_MakePoint(reported_longitude, reported_latitude), 4326)::geography
                    ELSE NULL END,
                    ST_SetSRID(ST_MakePoint(:lng, :lat), 4326)::geography,
                    :radius
                )
                SQL;
        }

        // CASE guards the cast even if the optimizer reorders predicates.
        // Old malformed or truncated hashes are not valid evidence.
        $sql = <<<'SQL'
            WITH distances AS (
                SELECT id, created_at,
                  CASE WHEN perceptual_hash ~* '^[0-9a-f]{64}$'
                       THEN bit_count(CAST('x' || lower(perceptual_hash) AS bit(256)) # CAST(:hash AS bit(256)))
                       ELSE 257
                  END AS distance
                FROM citizen_reports
                WHERE perceptual_hash IS NOT NULL AND created_at >= :start AND created_at <= :end
            SQL;
        $sql .= "\n".$spatial."\n".') SELECT id FROM distances WHERE distance <= :distance ORDER BY distance, created_at DESC, id LIMIT :limit';
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn($sql, $params, $types);
        $matches = [];
        foreach ($ids as $id) {
            if (!is_string($id)) {
                continue;
            }
            $report = $this->find(Uuid::fromString($id));
            if ($report instanceof CitizenReport) {
                $matches[] = $report;
            }
        }

        return $matches;
    }

    /**
     * @return CitizenReport[]
     */
    public function findPendingReports(): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.validationStatus = :status')
            ->setParameter('status', ValidationStatus::PENDING)
            ->orderBy('r.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return CitizenReport[]
     */
    public function findReportsNeedingReview(int $limit = 50): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.validationStatus = :status')
            ->setParameter('status', ValidationStatus::PENDING)
            ->orderBy('r.severityLevel', 'DESC')
            ->addOrderBy('r.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $qb = $this->createQueryBuilder('r')
            ->select('r.validationStatus', 'COUNT(r.id) as cnt')
            ->groupBy('r.validationStatus');

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $statusName = $row['validationStatus'] instanceof ValidationStatus
                ? $row['validationStatus']->value
                : $row['validationStatus'];
            $results[$statusName] = (int) $row['cnt'];
        }

        return $results;
    }
}
