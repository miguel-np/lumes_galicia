<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\CitizenReport;

final readonly class ReportStatusDto
{
    /**
     * @param array<string, mixed>      $scores
     * @param array<string, mixed>|null $aiLabels
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $severity,
        public array $scores,
        public ?array $aiLabels,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(CitizenReport $report): self
    {
        return new self(
            id: $report->getId()->toRfc4122(),
            status: $report->getValidationStatus()->value,
            severity: $report->getSeverityLevel()->value,
            scores: [
                'technical' => $report->getTechnicalScore(),
                'ai' => $report->getAiScore(),
                'combined' => $report->getCombinedScore(),
            ],
            aiLabels: $report->getAiLabels(),
            createdAt: $report->getCreatedAt()->format('c'),
            updatedAt: $report->getUpdatedAt()->format('c'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'severity' => $this->severity,
            'scores' => $this->scores,
            'ai_labels' => $this->aiLabels,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
