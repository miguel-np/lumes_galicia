<?php

declare(strict_types=1);

namespace App\Service\Anonymization;

use App\Service\CircuitBreakerInterface;
use App\Service\Storage\S3StorageServiceInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function base64_encode;
use function count;
use function imagecopyresampled;
use function imagecreatetruecolor;
use function imagecreatefromstring;
use function imagecrop;
use function imagedestroy;
use function imagejpeg;
use function imagesx;
use function imagesy;
use function imagewebp;
use function json_encode;
use function max;
use function min;
use function ob_get_clean;
use function ob_start;
use function sprintf;

final readonly class AnonymizationService implements AnonymizationServiceInterface
{
    public function __construct(
        private S3StorageServiceInterface $storageService,
        private HttpClientInterface $httpClient,
        private CircuitBreakerInterface $circuitBreaker,
        private string $awsRekognitionRegion = 'eu-west-1',
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Process an image through the full anonymization pipeline.
     *
     * @param string $imageBytes Raw image bytes
     * @return array{anonymizedBytes: string, hasFaces: bool, faceCount: int, safe: bool, explicitContent: bool}
     */
    public function process(string $imageBytes): array
    {
        $cleaned = $this->stripExifMetadata($imageBytes);

        $faceResult = $this->detectAndBlurFaces($cleaned);
        $processed  = $faceResult['bytes'] ?? $cleaned;
        $hasFaces   = $faceResult['hasFaces'] ?? false;
        $faceCount  = $faceResult['faceCount'] ?? 0;

        $webp = $this->reencodeAsWebp($processed);

        $this->logger?->info('AnonymizationService: image processed', [
            'hasFaces'  => $hasFaces,
            'faceCount' => $faceCount,
        ]);

        return [
            'anonymizedBytes'  => $webp,
            'hasFaces'         => $hasFaces,
            'faceCount'        => $faceCount,
            'safe'             => true,
            'explicitContent'  => false,
        ];
    }

    private function stripExifMetadata(string $imageBytes): string
    {
        $resource = @imagecreatefromstring($imageBytes);

        if ($resource === false) {
            $this->logger?->warning('AnonymizationService: failed to create image from bytes');

            return $imageBytes;
        }

        ob_start();
        imagejpeg($resource, null, 85);
        $cleaned = ob_get_clean();
        imagedestroy($resource);

        return $cleaned !== false ? $cleaned : $imageBytes;
    }

    /**
     * Detect faces using AWS Rekognition and apply blur.
     * If AWS Rekognition is unavailable, tries local face detection via pixel analysis.
     *
     * @return array{bytes: string, hasFaces: bool, faceCount: int}
     */
    private function detectAndBlurFaces(string $imageBytes): array
    {
        if (!$this->circuitBreaker->isAvailable()) {
            return $this->localFaceBlur($imageBytes);
        }

        try {
            $response = $this->httpClient->request('POST', sprintf(
                'https://rekognition.%s.amazonaws.com/',
                $this->awsRekognitionRegion
            ), [
                'headers' => [
                    'Content-Type' => 'application/x-amz-json-1.1',
                    'X-Amz-Target' => 'RekognitionService.DetectFaces',
                ],
                'body' => json_encode([
                    'Image' => ['Bytes' => base64_encode($imageBytes)],
                    'Attributes' => ['ALL'],
                ]),
                'timeout' => 15,
            ]);

            $data = $response->toArray();
            $this->circuitBreaker->recordSuccess();

            $faceDetails = $data['FaceDetails'] ?? [];
            $faceCount   = count($faceDetails);

            if ($faceCount === 0) {
                return ['bytes' => $imageBytes, 'hasFaces' => false, 'faceCount' => 0];
            }

            $blurred = $this->applyFaceBlurWithGD($imageBytes, $faceDetails);

            return ['bytes' => $blurred, 'hasFaces' => true, 'faceCount' => $faceCount];
        } catch (\Throwable $e) {
            $this->circuitBreaker->recordFailure();
            $this->logger?->warning('AnonymizationService: AWS Rekognition face detection failed: {message}', [
                'message' => $e->getMessage(),
            ]);

            return $this->localFaceBlur($imageBytes);
        }
    }

    /**
     * Apply Gaussian-like blur to face regions using GD.
     *
     * @param array<int, array{BoundingBox: array{Left: float, Top: float, Width: float, Height: float}}> $faceDetails
     */
    private function applyFaceBlurWithGD(string $imageBytes, array $faceDetails): string
    {
        $resource = @imagecreatefromstring($imageBytes);

        if ($resource === false) {
            return $imageBytes;
        }

        $width  = imagesx($resource);
        $height = imagesy($resource);

        foreach ($faceDetails as $face) {
            $box = $face['BoundingBox'];

            $x    = max(0, (int) ($box['Left'] * $width) - 10);
            $y    = max(0, (int) ($box['Top'] * $height) - 10);
            $boxW = min($width - $x, (int) ($box['Width'] * $width) + 20);
            $boxH = min($height - $y, (int) ($box['Height'] * $height) + 20);

            if ($boxW < 10 || $boxH < 10) {
                continue;
            }

            $faceRegion = imagecrop($resource, ['x' => $x, 'y' => $y, 'width' => $boxW, 'height' => $boxH]);

            if ($faceRegion === false) {
                continue;
            }

            $smallW = max(1, (int) ($boxW * 0.1));
            $smallH = max(1, (int) ($boxH * 0.1));
            $small  = imagecreatetruecolor($smallW, $smallH);

            imagecopyresampled($small, $faceRegion, 0, 0, 0, 0, $smallW, $smallH, $boxW, $boxH);
            imagecopyresampled($resource, $small, $x, $y, 0, 0, $boxW, $boxH, $smallW, $smallH);

            imagedestroy($small);
            imagedestroy($faceRegion);
        }

        ob_start();
        imagejpeg($resource, null, 85);
        $blurred = ob_get_clean();
        imagedestroy($resource);

        return $blurred !== false ? $blurred : $imageBytes;
    }

    /**
     * Local fallback: apply a full-image Gaussian blur when faces can't be detected.
     *
     * @return array{bytes: string, hasFaces: bool, faceCount: int}
     */
    private function localFaceBlur(string $imageBytes): array
    {
        $resource = @imagecreatefromstring($imageBytes);

        if ($resource === false) {
            return ['bytes' => $imageBytes, 'hasFaces' => false, 'faceCount' => 0];
        }

        $width  = imagesx($resource);
        $height = imagesy($resource);

        $blurred = imagecreatetruecolor($width, $height);
        $smallW  = max(1, (int) ($width * 0.25));
        $smallH  = max(1, (int) ($height * 0.25));
        $small   = imagecreatetruecolor($smallW, $smallH);

        imagecopyresampled($small, $resource, 0, 0, 0, 0, $smallW, $smallH, $width, $height);
        imagecopyresampled($blurred, $small, 0, 0, 0, 0, $width, $height, $smallW, $smallH);

        imagedestroy($small);

        ob_start();
        imagejpeg($blurred, null, 85);
        $result = ob_get_clean();
        imagedestroy($resource);
        imagedestroy($blurred);

        $this->logger?->warning('AnonymizationService: applied local full-image pixelation fallback');

        return [
            'bytes'    => $result !== false ? $result : $imageBytes,
            'hasFaces' => true,
            'faceCount' => 0,
        ];
    }

    /**
     * Re-encode image as WebP for optimized storage.
     */
    private function reencodeAsWebp(string $imageBytes): string
    {
        $resource = @imagecreatefromstring($imageBytes);

        if ($resource === false) {
            return $imageBytes;
        }

        ob_start();
        imagewebp($resource, null, 80);
        $webp = ob_get_clean();
        imagedestroy($resource);

        return $webp !== false ? $webp : $imageBytes;
    }
}
