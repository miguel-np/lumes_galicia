<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class ValidPerceptualHash extends Constraint
{
    #[HasNamedArguments]
    public function __construct(
        public string $message = 'El hash perceptual es demasiado similar a un reporte existente',
        public int $threshold = 8,
        mixed $options = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct($options, $groups, $payload);
    }

    public function validatedBy(): string
    {
        return ValidPerceptualHashValidator::class;
    }
}
