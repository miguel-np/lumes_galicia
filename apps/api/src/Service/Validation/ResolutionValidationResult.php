<?php

declare(strict_types=1);

namespace App\Service\Validation;

class ResolutionValidationResult
{
    public bool $isValid      = false;
    public int $width         = 0;
    public int $height        = 0;
    public int $fileSizeBytes = 0;
    public float $aspectRatio = 0.0;
    public bool $sizeExceeded = false;

    /** @var string[] */
    private array $errors = [];

    /** @var string[] */
    private array $warnings = [];

    public function addError(string $error): void
    {
        $this->errors[] = $error;
    }

    public function addWarning(string $warning): void
    {
        $this->warnings[] = $warning;
    }

    /**
     * @return string[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return string[]
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'is_valid'        => $this->isValid,
            'width'           => $this->width,
            'height'          => $this->height,
            'file_size_bytes' => $this->fileSizeBytes,
            'aspect_ratio'    => $this->aspectRatio,
            'size_exceeded'   => $this->sizeExceeded,
            'errors'          => $this->errors,
            'warnings'        => $this->warnings,
        ];
    }
}
