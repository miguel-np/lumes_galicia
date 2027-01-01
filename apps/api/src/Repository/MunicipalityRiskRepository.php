<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MunicipalityRisk;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MunicipalityRisk> */
class MunicipalityRiskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MunicipalityRisk::class);
    }

    public function findByCode(string $municipalityCode): ?MunicipalityRisk
    {
        return $this->findOneBy(['municipalityCode' => $municipalityCode]);
    }

    /**
     * @return MunicipalityRisk[]
     */
    public function findByHighRisk(float $threshold = 0.7): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.irdiScore >= :threshold')
            ->setParameter('threshold', $threshold)
            ->orderBy('m.irdiScore', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return MunicipalityRisk[]
     */
    public function findAllOrderedByRisk(): array
    {
        return $this->createQueryBuilder('m')
            ->orderBy('m.irdiScore', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findContainingMunicipality(float $lat, float $lng): ?MunicipalityRisk
    {
        return $this->createQueryBuilder('m')
            ->where('ST_Contains(m.geometry, ST_SetSRID(ST_MakePoint(:lng, :lat), 4326)) = true')
            ->setParameter('lat', $lat)
            ->setParameter('lng', $lng)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function updateOrCreate(string $code, string $name, float $irdiScore, float $fireHistory, float $vegetation, float $climate): MunicipalityRisk
    {
        $risk = $this->findByCode($code);

        if (null === $risk) {
            $risk = new MunicipalityRisk();
            $risk->setMunicipalityCode($code);
        }

        $risk->setMunicipalityName($name);
        $risk->setIrdiScore($irdiScore);
        $risk->setFireHistoryScore($fireHistory);
        $risk->setVegetationScore($vegetation);
        $risk->setClimateScore($climate);
        $risk->setLastUpdated(new \DateTimeImmutable());

        $this->getEntityManager()->persist($risk);
        $this->getEntityManager()->flush();

        return $risk;
    }

    public function save(MunicipalityRisk $risk): void
    {
        $this->getEntityManager()->persist($risk);
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }
}
