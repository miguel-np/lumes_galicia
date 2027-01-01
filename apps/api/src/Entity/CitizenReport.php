<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Repository\CitizenReportRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CitizenReportRepository::class)]
#[ORM\Table(name: 'citizen_reports')]
#[ORM\Index(name: 'idx_citizen_reports_status', columns: ['validation_status'])]
#[ORM\Index(name: 'idx_citizen_reports_created', columns: ['created_at'])]
#[ORM\Index(name: 'idx_citizen_reports_hash', columns: ['perceptual_hash'])]
#[ORM\Index(name: 'idx_citizen_reports_moderator', columns: ['moderator_id'])]
class CitizenReport
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    // Legacy storage column: new submissions contain a random per-report
    // marker unrelated to a contact, never a new telephone-derived hash.
    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $reporterPhoneHash;

    #[ORM\Column(type: Types::STRING, length: 2048, nullable: true)]
    private ?string $photoUrl = null;

    #[ORM\Column(type: Types::STRING, length: 1024, nullable: true)]
    private ?string $photoS3Key = null;

    #[ORM\Column(type: Types::FLOAT)]
    private float $reportedLatitude;

    #[ORM\Column(type: Types::FLOAT)]
    private float $reportedLongitude;

    #[ORM\Column(type: Types::STRING, length: 150, nullable: true)]
    private ?string $resolvedMunicipality = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $resolvedProvince = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $geocodingSourceVersion = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $exifLatitude = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $exifLongitude = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeInterface $exifTimestamp = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $deviceInfo = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reportDescription = null;

    #[ORM\Column(type: Types::STRING, length: 1000, nullable: true)]
    private ?string $publicDescription = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: SeverityLevel::class)]
    private SeverityLevel $severityLevel;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ValidationStatus::class)]
    private ValidationStatus $validationStatus;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $moderationNotes = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $aiLabels = null;

    #[ORM\Column(type: Types::STRING, length: 128, nullable: true)]
    private ?string $perceptualHash = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'is_duplicate_of_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?self $isDuplicateOf = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeInterface $updatedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeInterface $publishedAt = null;

    #[ORM\Column(type: Types::STRING, length: 2048, nullable: true)]
    private ?string $publishedPhotoUrl = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'moderator_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $moderator = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $technicalScore = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $aiScore = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $identityScore = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $reputationScore = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->validationStatus = ValidationStatus::PENDING;
        $this->severityLevel = SeverityLevel::LOW;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReporterPhoneHash(): string
    {
        return $this->reporterPhoneHash;
    }

    public function setReporterPhoneHash(string $reporterPhoneHash): self
    {
        $this->reporterPhoneHash = $reporterPhoneHash;

        return $this;
    }

    public function getPhotoUrl(): ?string
    {
        return $this->photoUrl;
    }

    public function setPhotoUrl(?string $photoUrl): self
    {
        $this->photoUrl = $photoUrl;

        return $this;
    }

    public function getPhotoS3Key(): ?string
    {
        return $this->photoS3Key;
    }

    public function setPhotoS3Key(?string $photoS3Key): self
    {
        $this->photoS3Key = $photoS3Key;

        return $this;
    }

    public function getReportedLatitude(): float
    {
        return $this->reportedLatitude;
    }

    public function setReportedLatitude(float $reportedLatitude): self
    {
        $this->reportedLatitude = $reportedLatitude;
        $this->clearResolvedLocation();

        return $this;
    }

    public function getReportedLongitude(): float
    {
        return $this->reportedLongitude;
    }

    public function setReportedLongitude(float $reportedLongitude): self
    {
        $this->reportedLongitude = $reportedLongitude;
        $this->clearResolvedLocation();

        return $this;
    }

    /** @param array{municipality: string, province: string, source_version: ?string} $location */
    public function setResolvedLocation(array $location): void
    {
        if (null === $location['source_version'] || '' === $location['municipality'] || '' === $location['province']) {
            $this->clearResolvedLocation();

            return;
        }
        $this->resolvedMunicipality = $location['municipality'];
        $this->resolvedProvince = $location['province'];
        $this->geocodingSourceVersion = $location['source_version'];
    }

    private function clearResolvedLocation(): void
    {
        $this->resolvedMunicipality = null;
        $this->resolvedProvince = null;
        $this->geocodingSourceVersion = null;
    }

    /** @return array{municipality: string, province: string, source_version: ?string} */
    public function getResolvedLocation(): array
    {
        return [
            'municipality' => $this->resolvedMunicipality ?? '',
            'province' => $this->resolvedProvince ?? '',
            'source_version' => $this->geocodingSourceVersion,
        ];
    }

    public function getExifLatitude(): ?float
    {
        return $this->exifLatitude;
    }

    public function setExifLatitude(?float $exifLatitude): self
    {
        $this->exifLatitude = $exifLatitude;

        return $this;
    }

    public function getExifLongitude(): ?float
    {
        return $this->exifLongitude;
    }

    public function setExifLongitude(?float $exifLongitude): self
    {
        $this->exifLongitude = $exifLongitude;

        return $this;
    }

    public function getExifTimestamp(): ?\DateTimeInterface
    {
        return $this->exifTimestamp;
    }

    public function setExifTimestamp(?\DateTimeInterface $exifTimestamp): self
    {
        $this->exifTimestamp = null === $exifTimestamp ? null : \DateTimeImmutable::createFromInterface($exifTimestamp);

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getDeviceInfo(): ?array
    {
        return $this->deviceInfo;
    }

    /** @param array<string, mixed>|null $deviceInfo */
    public function setDeviceInfo(?array $deviceInfo): self
    {
        $this->deviceInfo = $deviceInfo;

        return $this;
    }

    public function getReportDescription(): ?string
    {
        return $this->reportDescription;
    }

    public function setReportDescription(?string $reportDescription): self
    {
        $this->reportDescription = $reportDescription;

        return $this;
    }

    public function getPublicDescription(): ?string
    {
        return $this->publicDescription;
    }

    public function setPublicDescription(?string $description): self
    {
        $trimmed = null === $description ? '' : trim($description);
        $this->publicDescription = '' === $trimmed ? null : $trimmed;

        return $this;
    }

    public function getSeverityLevel(): SeverityLevel
    {
        return $this->severityLevel;
    }

    public function setSeverityLevel(SeverityLevel $severityLevel): self
    {
        $this->severityLevel = $severityLevel;

        return $this;
    }

    public function getValidationStatus(): ValidationStatus
    {
        return $this->validationStatus;
    }

    public function setValidationStatus(ValidationStatus $validationStatus): self
    {
        $this->validationStatus = $validationStatus;

        return $this;
    }

    public function getModerationNotes(): ?string
    {
        return $this->moderationNotes;
    }

    public function setModerationNotes(?string $moderationNotes): self
    {
        $this->moderationNotes = $moderationNotes;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getAiLabels(): ?array
    {
        return $this->aiLabels;
    }

    /** @param array<string, mixed>|null $aiLabels */
    public function setAiLabels(?array $aiLabels): self
    {
        $this->aiLabels = $aiLabels;

        return $this;
    }

    public function getPerceptualHash(): ?string
    {
        return $this->perceptualHash;
    }

    public function setPerceptualHash(?string $perceptualHash): self
    {
        $this->perceptualHash = $perceptualHash;

        return $this;
    }

    public function getIsDuplicateOf(): ?self
    {
        return $this->isDuplicateOf;
    }

    public function setIsDuplicateOf(?self $isDuplicateOf): self
    {
        $this->isDuplicateOf = $isDuplicateOf;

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

    public function getPublishedAt(): ?\DateTimeInterface
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?\DateTimeInterface $publishedAt): self
    {
        $this->publishedAt = null === $publishedAt ? null : \DateTimeImmutable::createFromInterface($publishedAt);

        return $this;
    }

    public function getPublishedPhotoUrl(): ?string
    {
        return $this->publishedPhotoUrl;
    }

    public function setPublishedPhotoUrl(?string $publishedPhotoUrl): self
    {
        $this->publishedPhotoUrl = $publishedPhotoUrl;

        return $this;
    }

    public function getModerator(): ?User
    {
        return $this->moderator;
    }

    public function setModerator(?User $moderator): self
    {
        $this->moderator = $moderator;

        return $this;
    }

    public function getTechnicalScore(): ?float
    {
        return $this->technicalScore;
    }

    public function setTechnicalScore(?float $technicalScore): self
    {
        $this->technicalScore = $technicalScore;

        return $this;
    }

    public function getAiScore(): ?float
    {
        return $this->aiScore;
    }

    public function setAiScore(?float $aiScore): self
    {
        $this->aiScore = $aiScore;

        return $this;
    }

    public function getIdentityScore(): ?float
    {
        return $this->identityScore;
    }

    public function setIdentityScore(?float $identityScore): self
    {
        $this->identityScore = $identityScore;

        return $this;
    }

    public function getReputationScore(): ?float
    {
        return $this->reputationScore;
    }

    public function setReputationScore(?float $reputationScore): self
    {
        $this->reputationScore = $reputationScore;

        return $this;
    }

    public function getCombinedScore(): float
    {
        $scores = array_filter([
            $this->technicalScore,
            $this->aiScore,
            $this->identityScore,
            $this->reputationScore,
        ], static fn ($s) => null !== $s);

        if (0 === \count($scores)) {
            return 0.0;
        }

        return round(array_sum($scores) / \count($scores), 4);
    }
}
