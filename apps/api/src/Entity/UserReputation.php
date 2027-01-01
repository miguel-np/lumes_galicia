<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserReputationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserReputationRepository::class)]
#[ORM\Table(name: 'user_reputations')]
class UserReputation
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 1.0])]
    private float $score = 1.0;

    #[ORM\Column(type: Types::FLOAT, options: ['default' => 0.0])]
    private float $totalWeight = 0.0;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $reportCount = 0;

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

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getScore(): float
    {
        return $this->score;
    }

    public function setScore(float $score): self
    {
        $this->score = $score;

        return $this;
    }

    public function getTotalWeight(): float
    {
        return $this->totalWeight;
    }

    public function setTotalWeight(float $totalWeight): self
    {
        $this->totalWeight = $totalWeight;

        return $this;
    }

    public function getReportCount(): int
    {
        return $this->reportCount;
    }

    public function setReportCount(int $reportCount): self
    {
        $this->reportCount = $reportCount;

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
}
