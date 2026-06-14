<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterUserDto
{
    public function __construct(
        #[Assert\NotBlank(message: 'El email es obligatorio')]
        #[Assert\Email(message: 'El email no es válido')]
        public string $email,

        #[Assert\NotBlank(message: 'La contraseña es obligatoria')]
        #[Assert\Length(min: 8, minMessage: 'La contraseña debe tener al menos {{ limit }} caracteres')]
        public string $password,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            email: (string) ($data['email'] ?? ''),
            password: (string) ($data['password'] ?? ''),
        );
    }
}
