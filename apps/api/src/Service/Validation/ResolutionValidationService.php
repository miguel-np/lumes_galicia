<?php

declare(strict_types=1);

namespace App\Service\Validation;

use Psr\Log\LoggerInterface;

final readonly class ResolutionValidationService implements ResolutionValidationServiceInterface
{
    private const int MAX_IMAGE_PIXELS = 25_000_000;

    public function __construct(
        private int $minWidth = 640,
        private int $minHeight = 480,
        private int $maxSizeBytes = 10485760,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function getMaxSizeBytes(): int
    {
        return $this->maxSizeBytes;
    }

    public function validate(string $imageBytes): ResolutionValidationResult
    {
        $result = new ResolutionValidationResult();

        $size = \strlen($imageBytes);
        $result->fileSizeBytes = $size;

        if ($size > $this->maxSizeBytes) {
            $result->addError(\sprintf(
                'ResolutionValidationService: file size %d bytes exceeds maximum %d bytes',
                $size,
                $this->maxSizeBytes,
            ));
            $result->sizeExceeded = true;

            return $result;
        }

        // Read dimensions and format before allocating a decoded pixel buffer.
        $metadata = @getimagesizefromstring($imageBytes);
        if (false === $metadata || !in_array($metadata[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $result->addError('ResolutionValidationService: unable to decode image or unsupported format');

            return $result;
        }
        if ($metadata[0] <= 0 || $metadata[1] <= 0 || $metadata[0] > intdiv(self::MAX_IMAGE_PIXELS, $metadata[1])) {
            $result->addError('ResolutionValidationService: image exceeds maximum permitted pixel count');
            $result->sizeExceeded = true;

            return $result;
        }

        $image = @imagecreatefromstring($imageBytes);

        if (false === $image) {
            $result->addError('ResolutionValidationService: unable to decode image');

            return $result;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        $result->width = $width;
        $result->height = $height;
        $result->fileSizeBytes = $size;

        if ($width < $this->minWidth) {
            $result->addError(\sprintf(
                'ResolutionValidationService: width %d is below minimum %d',
                $width,
                $this->minWidth,
            ));
        }

        if ($height < $this->minHeight) {
            $result->addError(\sprintf(
                'ResolutionValidationService: height %d is below minimum %d',
                $height,
                $this->minHeight,
            ));
        }

        $aspectRatio = $width / $height;

        if ($aspectRatio < 0.25 || $aspectRatio > 4.0) {
            $result->addWarning(\sprintf(
                'ResolutionValidationService: unusual aspect ratio %.4f',
                $aspectRatio,
            ));
        }

        $result->aspectRatio = $aspectRatio;
        $result->isValid = empty($result->getErrors()) && !$result->sizeExceeded;

        $this->logger?->debug('ResolutionValidationService: validation complete', [
            'is_valid' => $result->isValid,
            'width' => $width,
            'height' => $height,
            'size' => $size,
        ]);

        return $result;
    }

    public function validateFromPath(string $filePath): ResolutionValidationResult
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            $result = new ResolutionValidationResult();
            $result->addError('ResolutionValidationService: file not found or not readable: '.$filePath);

            return $result;
        }

        $imageBytes = file_get_contents($filePath);

        if (false === $imageBytes) {
            $result = new ResolutionValidationResult();
            $result->addError('ResolutionValidationService: unable to read file: '.$filePath);

            return $result;
        }

        return $this->validate($imageBytes);
    }
}
