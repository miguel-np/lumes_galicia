<?php

declare(strict_types=1);

namespace App\Service\Validation;

use App\Service\Validation\ResolutionValidationResult;

interface ResolutionValidationServiceInterface
{
    public function validate(string $imageBytes): ResolutionValidationResult;

    public function validateFromPath(string $path): ResolutionValidationResult;
}
