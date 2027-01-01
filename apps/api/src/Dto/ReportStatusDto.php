<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;

/** Public status only; moderation evidence belongs to authorized endpoints. */
final readonly class ReportStatusDto
{
    private function __construct(
        public string $id,
        public string $severity,
        public string $municipality,
        public string $province,
        public ?string $locationSource,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(CitizenReport $report): self
    {
        if (ValidationStatus::VALIDATED !== $report->getValidationStatus()) {
            throw new \LogicException('A report must be validated to have a public status.');
        }
        $geo = $report->getResolvedLocation();

        return new self(
            id: $report->getId()->toRfc4122(),
            severity: $report->getSeverityLevel()->value,
            municipality: $geo['municipality'],
            province: $geo['province'],
            locationSource: $geo['source_version'],
            createdAt: $report->getCreatedAt()->format('c'),
            updatedAt: $report->getUpdatedAt()->format('c'),
        );
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => ValidationStatus::VALIDATED->value,
            'severity' => $this->severity,
            'municipality' => $this->municipality,
            'province' => $this->province,
            'location_source' => $this->locationSource,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
