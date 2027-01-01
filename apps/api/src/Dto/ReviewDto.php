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

    /**
     * @param array<string, mixed> $data
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            action: (string) ($data['action'] ?? ''),
            notes: isset($data['notes']) ? (string) $data['notes'] : null,
        );
    }
}
