<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Enum\SeverityLevel;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateReportDto
{
    /** @param array<string, mixed> $exifData */
    public function __construct(
        #[Assert\NotBlank(message: 'La latitud es obligatoria')]
        #[Assert\Type(type: 'float', message: 'La latitud debe ser un número')]
        #[Assert\Range(min: 41.0, max: 44.0, notInRangeMessage: 'La latitud debe estar en Galicia')]
        public float $latitude,

        #[Assert\NotBlank(message: 'La longitud es obligatoria')]
        #[Assert\Type(type: 'float', message: 'La longitud debe ser un número')]
        #[Assert\Range(min: -9.5, max: -6.5, notInRangeMessage: 'La longitud debe estar en Galicia')]
        public float $longitude,

        #[Assert\NotBlank(message: 'El hash del teléfono es obligatorio')]
        #[Assert\Type(type: 'string', message: 'El hash del teléfono debe ser un texto')]
        public string $phoneHash,

        #[Assert\Choice(
            choices: ['low', 'medium', 'high', 'critical'],
            message: 'La severidad debe ser: low, medium, high o critical',
        )]
        public ?string $severity = null,

        #[Assert\Type(type: 'string', message: 'La descripción debe ser un texto')]
        public ?string $description = null,

        #[Assert\Type(type: 'string', message: 'La URL de la foto debe ser un texto')]
        public ?string $photoUrl = null,

        #[Assert\Type(type: 'string', message: 'La imagen en base64 debe ser un texto')]
        public ?string $photoBase64 = null,

        #[Assert\Type(type: 'array', message: 'Los datos EXIF deben ser un array')]
        public array $exifData = [],
    ) {
    }

    public function getSeverityEnum(): SeverityLevel
    {
        return SeverityLevel::tryFrom($this->severity ?? '') ?? SeverityLevel::LOW;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            latitude: (float) ($data['latitude'] ?? 0.0),
            longitude: (float) ($data['longitude'] ?? 0.0),
            phoneHash: (string) ($data['phone_hash'] ?? ''),
            severity: isset($data['severity']) ? (string) $data['severity'] : null,
            description: isset($data['description']) ? (string) $data['description'] : null,
            photoUrl: isset($data['photo_url']) ? (string) $data['photo_url'] : null,
            photoBase64: isset($data['photo_base64']) ? (string) $data['photo_base64'] : null,
            exifData: isset($data['exif_data']) && is_array($data['exif_data']) ? $data['exif_data'] : [],
        );
    }
}
