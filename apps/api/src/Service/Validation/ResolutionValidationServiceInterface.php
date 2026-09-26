<?php

declare(strict_types=1);

namespace App\Service\Validation;

interface ResolutionValidationServiceInterface
{
    public function validate(string $imageBytes): ResolutionValidationResult;

    public function validateFromPath(string $path): ResolutionValidationResult;
}
