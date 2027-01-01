<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditIdentity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AuditIdentity> */
class AuditIdentityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditIdentity::class);
    }

    public function findBySessionHash(string $sessionHash): ?AuditIdentity
    {
        return $this->createQueryBuilder('a')
            ->where('a.sessionHash = :sessionHash')
            ->andWhere('a.expiresAt > :now')
            ->setParameter('sessionHash', $sessionHash)
            ->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return AuditIdentity[]
     */
    public function findExpired(): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.expiresAt < :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getResult();
    }

    public function deleteExpired(): int
    {
        return $this->createQueryBuilder('a')
            ->delete()
            ->where('a.expiresAt < :now')
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->execute();
    }
}
