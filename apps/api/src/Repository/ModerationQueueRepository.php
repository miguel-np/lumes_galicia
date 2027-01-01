<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<ModerationQueue> */
class ModerationQueueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModerationQueue::class);
    }

    /**
     * @return ModerationQueue[]
     */
    public function findPendingByPriority(int $limit = 20): array
    {
        return $this->createQueryBuilder('q')
            ->where('q.status = :status')
            ->setParameter('status', ModerationStatus::PENDING)
            ->orderBy('q.priority', 'DESC')
            ->addOrderBy('q.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return list<ModerationQueue> */
    public function findAccessibleForModerator(Uuid $userId, string $status, int $limit, bool $supervision = false): array
    {
        $qb = $this->createQueryBuilder('q');
        if ($supervision) {
            $qb->where('q.status IN (:active)')
                ->setParameter('active', [ModerationStatus::PENDING->value, ModerationStatus::IN_REVIEW->value]);
        } elseif ('active' === $status) {
            $qb->where('(q.status = :pending AND q.assignedTo IS NULL) OR (q.status IN (:active) AND q.assignedTo = :userId)')
                ->setParameter('pending', ModerationStatus::PENDING)
                ->setParameter('active', [ModerationStatus::PENDING->value, ModerationStatus::IN_REVIEW->value])
                ->setParameter('userId', $userId, 'uuid');
        } elseif ('pending' === $status) {
            $qb->where('q.status = :pending AND (q.assignedTo IS NULL OR q.assignedTo = :userId)')
                ->setParameter('pending', ModerationStatus::PENDING)
                ->setParameter('userId', $userId, 'uuid');
        } else {
            $qb->where('q.status = :status AND q.assignedTo = :userId')
                ->setParameter('status', ModerationStatus::from($status))
                ->setParameter('userId', $userId, 'uuid');
        }

        return $qb->orderBy('q.priority', 'DESC')
            ->addOrderBy('q.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** Call only within a transaction; reload after acquiring the database row lock. */
    public function findForUpdate(Uuid $id): ?ModerationQueue
    {
        $item = $this->find($id, LockMode::PESSIMISTIC_WRITE);
        if (null !== $item) {
            $this->getEntityManager()->refresh($item, LockMode::PESSIMISTIC_WRITE);
        }

        return $item;
    }

    public function findNextForModerator(): ?ModerationQueue
    {
        return $this->createQueryBuilder('q')
            ->where('q.status = :status')
            ->andWhere('q.assignedTo IS NULL')
            ->setParameter('status', ModerationStatus::PENDING)
            ->orderBy('q.priority', 'DESC')
            ->addOrderBy('q.createdAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return ModerationQueue[]
     */
    public function findAssignedToUser(Uuid $userId): array
    {
        return $this->createQueryBuilder('q')
            ->where('q.assignedTo = :userId')
            ->andWhere('q.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', ModerationStatus::IN_REVIEW)
            ->orderBy('q.updatedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $qb = $this->createQueryBuilder('q')
            ->select('q.status', 'COUNT(q.id) as cnt')
            ->groupBy('q.status');

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $statusName = $row['status'] instanceof ModerationStatus
                ? $row['status']->value
                : $row['status'];
            $results[$statusName] = (int) $row['cnt'];
        }

        return $results;
    }

    public function findOneByReportId(Uuid $reportId): ?ModerationQueue
    {
        return $this->createQueryBuilder('q')
            ->where('q.report = :reportId')
            ->setParameter('reportId', $reportId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
