<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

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
     * @return CitizenReport[]
     */
    public function findDuplicatesByPerceptualHash(string $perceptualHash, int $maxDistance = 8): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.perceptualHash IS NOT NULL')
            ->andWhere('r.id != :currentId')
            ->setParameter('currentId', '00000000-0000-0000-0000-000000000000')
            ->getQuery()
            ->getResult();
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
