<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\ModerationQueue;

final readonly class ModerationQueueItemDto
{
    public function __construct(
        public string $id,
        public string $reportId,
        public string $status,
        public int $priority,
        public string $severity,
        public ?string $photoUrl,
        public ?string $description,
        public float $latitude,
        public float $longitude,
        public ?float $aiScore,
        public ?float $technicalScore,
        public ?string $assignedTo,
        public string $createdAt,
    ) {
    }

    public static function fromModerationQueue(ModerationQueue $item): self
    {
        $report = $item->getReport();

        return new self(
            id: $item->getId()->toRfc4122(),
            reportId: $report->getId()->toRfc4122(),
            status: $item->getStatus()->value,
            priority: $item->getPriority(),
            severity: $report->getSeverityLevel()->value,
            photoUrl: $report->getPhotoUrl(),
            description: $report->getReportDescription(),
            latitude: $report->getReportedLatitude(),
            longitude: $report->getReportedLongitude(),
            aiScore: $report->getAiScore(),
            technicalScore: $report->getTechnicalScore(),
            assignedTo: $item->getAssignedTo()?->getEmail(),
            createdAt: $item->getCreatedAt()->format('c'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'report_id'       => $this->reportId,
            'status'          => $this->status,
            'priority'        => $this->priority,
            'severity'        => $this->severity,
            'photo_url'       => $this->photoUrl,
            'description'     => $this->description,
            'latitude'        => $this->latitude,
            'longitude'       => $this->longitude,
            'ai_score'        => $this->aiScore,
            'technical_score' => $this->technicalScore,
            'assigned_to'     => $this->assignedTo,
            'created_at'      => $this->createdAt,
        ];
    }
}
