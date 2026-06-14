<?php

declare(strict_types=1);

namespace App\Validator;

use Attribute;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

use const PHP_INT_MAX;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class ValidImageUrl extends Constraint
{
    #[HasNamedArguments]
    public function __construct(
        public string $message = 'La URL de la imagen no es válida o no es accesible',
        public int $maxSizeBytes = 10_485_760,
        public bool $checkContentType = true,
        mixed $options = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        if (isset($_ENV['IMAGE_MAX_SIZE_BYTES']) && $_ENV['IMAGE_MAX_SIZE_BYTES'] !== '') {
            $envValue = (int) $_ENV['IMAGE_MAX_SIZE_BYTES'];
            if ($envValue > 0) {
                $this->maxSizeBytes = $envValue;
            }
        }

        parent::__construct($options, $groups, $payload);
    }

    public function validatedBy(): string
    {
        return ValidImageUrlValidator::class;
    }
}
