<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MunicipalityRiskRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: MunicipalityRiskRepository::class)]
#[ORM\Table(name: 'municipality_risks')]
#[ORM\Index(name: 'idx_municipality_risks_geometry', columns: ['geometry'], flags: ['spatial'])]
#[ORM\UniqueConstraint(name: 'uniq_mr_code', columns: ['municipality_code'])]
class MunicipalityRisk
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 10)]
    private string $municipalityCode;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $municipalityName;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 0.0])]
    private float $irdiScore = 0.0;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 0.0])]
    private float $fireHistoryScore = 0.0;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 0.0])]
    private float $vegetationScore = 0.0;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 0.0])]
    private float $climateScore = 0.0;

    #[ORM\Column(type: 'geography', nullable: true)]
    private ?string $geometry = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $lastUpdated;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->lastUpdated = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getMunicipalityCode(): string
    {
        return $this->municipalityCode;
    }

    public function setMunicipalityCode(string $municipalityCode): self
    {
        $this->municipalityCode = $municipalityCode;

        return $this;
    }

    public function getMunicipalityName(): string
    {
        return $this->municipalityName;
    }

    public function setMunicipalityName(string $municipalityName): self
    {
        $this->municipalityName = $municipalityName;

        return $this;
    }

    public function getIrdiScore(): float
    {
        return $this->irdiScore;
    }

    public function setIrdiScore(float $irdiScore): self
    {
        $this->irdiScore = $irdiScore;

        return $this;
    }

    public function getFireHistoryScore(): float
    {
        return $this->fireHistoryScore;
    }

    public function setFireHistoryScore(float $fireHistoryScore): self
    {
        $this->fireHistoryScore = $fireHistoryScore;

        return $this;
    }

    public function getVegetationScore(): float
    {
        return $this->vegetationScore;
    }

    public function setVegetationScore(float $vegetationScore): self
    {
        $this->vegetationScore = $vegetationScore;

        return $this;
    }

    public function getClimateScore(): float
    {
        return $this->climateScore;
    }

    public function setClimateScore(float $climateScore): self
    {
        $this->climateScore = $climateScore;

        return $this;
    }

    public function getLastUpdated(): \DateTimeInterface
    {
        return $this->lastUpdated;
    }

    public function setLastUpdated(\DateTimeInterface $lastUpdated): self
    {
        $this->lastUpdated = \DateTimeImmutable::createFromInterface($lastUpdated);

        return $this;
    }

    public function getGeometry(): ?string
    {
        return $this->geometry;
    }

    public function setGeometry(?string $geometry): self
    {
        $this->geometry = $geometry;

        return $this;
    }
}
