<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Enum\ModerationStatus;
use App\Repository\ModerationQueueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ModerationQueueRepository::class)]
#[ORM\Table(name: 'moderation_queues')]
#[ORM\Index(name: 'idx_mq_status', columns: ['status'])]
#[ORM\Index(name: 'idx_mq_priority', columns: ['priority'])]
#[ORM\Index(name: 'idx_mq_assigned', columns: ['assigned_to_id'])]
class ModerationQueue
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: CitizenReport::class)]
    #[ORM\JoinColumn(name: 'report_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CitizenReport $report;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assigned_to_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $assignedTo = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ModerationStatus::class)]
    private ModerationStatus $status;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $priority = 0;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $updatedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeInterface $reviewedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reviewNotes = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->status = ModerationStatus::PENDING;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReport(): CitizenReport
    {
        return $this->report;
    }

    public function setReport(CitizenReport $report): self
    {
        $this->report = $report;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): self
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getStatus(): ModerationStatus
    {
        return $this->status;
    }

    public function setStatus(ModerationStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): self
    {
        $this->createdAt = \DateTimeImmutable::createFromInterface($createdAt);

        return $this;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): self
    {
        $this->updatedAt = \DateTimeImmutable::createFromInterface($updatedAt);

        return $this;
    }

    public function getReviewedAt(): ?\DateTimeInterface
    {
        return $this->reviewedAt;
    }

    public function setReviewedAt(?\DateTimeInterface $reviewedAt): self
    {
        $this->reviewedAt = null === $reviewedAt ? null : \DateTimeImmutable::createFromInterface($reviewedAt);

        return $this;
    }

    public function getReviewNotes(): ?string
    {
        return $this->reviewNotes;
    }

    public function setReviewNotes(?string $reviewNotes): self
    {
        $this->reviewNotes = $reviewNotes;

        return $this;
    }

    public function markInReview(?User $assignedTo): void
    {
        $this->status = ModerationStatus::IN_REVIEW;
        $this->assignedTo = $assignedTo;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function approve(?string $notes = null): void
    {
        $this->status = ModerationStatus::APPROVED;
        $this->reviewedAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();

        if (null !== $notes) {
            $this->reviewNotes = $notes;
        }
    }

    public function reject(string $notes): void
    {
        $this->status = ModerationStatus::REJECTED;
        $this->reviewNotes = $notes;
        $this->reviewedAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }
}
