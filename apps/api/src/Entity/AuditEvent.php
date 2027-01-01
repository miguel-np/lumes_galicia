<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AuditEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: AuditEventRepository::class)]
#[ORM\Table(name: 'audit_events')]
#[ORM\Index(name: 'idx_ae_session', columns: ['session_hash'])]
#[ORM\Index(name: 'idx_ae_type', columns: ['event_type'])]
#[ORM\Index(name: 'idx_ae_created', columns: ['created_at'])]
class AuditEvent
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $sessionHash;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $eventType;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSONB)]
    private array $eventData;

    #[ORM\Column(type: Types::STRING, length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSessionHash(): string
    {
        return $this->sessionHash;
    }

    public function setSessionHash(string $sessionHash): self
    {
        $this->sessionHash = $sessionHash;

        return $this;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function setEventType(string $eventType): self
    {
        $this->eventType = $eventType;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getEventData(): array
    {
        return $this->eventData;
    }

    /** @param array<string, mixed> $eventData */
    public function setEventData(array $eventData): self
    {
        $this->eventData = $eventData;

        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): self
    {
        $this->ipAddress = $ipAddress;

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
}
