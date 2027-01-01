<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReviewDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'La acción es obligatoria')]
        #[Assert\Choice(
            choices: ['approve', 'reject'],
            message: 'La acción debe ser "approve" o "reject"',
        )]
        public string $action,

        #[Assert\Type(type: 'string', message: 'Las notas deben ser un texto')]
        #[Assert\Length(max: 2000, maxMessage: 'Las notas no pueden superar 2000 caracteres')]
        public ?string $notes = null,

        #[Assert\Length(max: 1000, maxMessage: 'La descripción pública no puede superar 1000 caracteres')]
        public ?string $publicDescription = null,
        public bool $publicDescriptionReviewed = false,
    ) {
    }

    public function isReject(): bool
    {
        return 'reject' === $this->action;
    }

    public function hasNotes(): bool
    {
        return null !== $this->notes && '' !== trim($this->notes);
    }

    public function hasPublicDescription(): bool
    {
        return null !== $this->publicDescription && '' !== trim($this->publicDescription);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            action: (string) ($data['action'] ?? ''),
            notes: isset($data['notes']) ? (string) $data['notes'] : null,
            publicDescription: isset($data['public_description']) ? (string) $data['public_description'] : null,
            publicDescriptionReviewed: true === ($data['public_description_reviewed'] ?? false),
        );
    }
}
