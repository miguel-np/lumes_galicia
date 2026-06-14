<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class ValidGalicianCoordinates extends Constraint
{
    #[HasNamedArguments]
    public function __construct(
        public string $message = 'Las coordenadas deben estar dentro de Galicia (41°N-44°N, 9.5°W-6.5°W)',
        mixed $options = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct($options, $groups, $payload);
    }

    public function validatedBy(): string
    {
        return ValidGalicianCoordinatesValidator::class;
    }
}
