<?php

declare(strict_types=1);

namespace App\Service\Scoring;

use App\Service\CircuitBreakerInterface;
use App\Service\Validation\ResolutionValidationServiceInterface;
use Aws\Credentials\Credentials;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Psr7\Request;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class ImageScoringService implements ImageScoringServiceInterface
{
    private HttpClientInterface $httpClient;

    public function __construct(
        private readonly CircuitBreakerInterface $googleCircuitBreaker,
        private readonly CircuitBreakerInterface $awsCircuitBreaker,
        private readonly CircuitBreakerInterface $hiveCircuitBreaker,
        private readonly ResolutionValidationServiceInterface $resolutionValidator,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $googleVisionApiKey = '',
        private readonly string $googleVisionEndpoint = 'https://vision.googleapis.com/v1/images:annotate',
        private readonly string $awsRekognitionKey = '',
        private readonly string $awsRekognitionSecret = '',
        private readonly string $awsRekognitionRegion = 'eu-west-1',
        private readonly string $hiveModerationApiKey = '',
        private readonly string $hiveModerationApiUrl = 'https://api.thehive.ai/api/v2/task/sync',
        private readonly int $timeoutSeconds = 45,
        private readonly bool $allowExternalPrivateMedia = false,
        ?HttpClientInterface $httpClient = null,
    ) {
        if ($this->timeoutSeconds < 1 || $this->timeoutSeconds > 45) {
            throw new \InvalidArgumentException('Image scoring timeout must be between 1 and 45 seconds.');
        }
        $this->httpClient = ($httpClient ?? HttpClient::create())->withOptions([
            'timeout' => $this->timeoutSeconds,
            'max_duration' => $this->timeoutSeconds,
            'max_redirects' => 0,
            'buffer' => true,
            'on_progress' => static function (int $downloaded, int $downloadSize): void {
                if ($downloaded > 2_097_152 || $downloadSize > 2_097_152) {
                    throw new \RuntimeException('Image scoring response exceeded size limit.');
                }
            },
        ]);
    }

    public function scoreBytes(string $imageBytes): AggregatedScore
    {
        $score = new AggregatedScore();
        if (!$this->resolutionValidator->validate($imageBytes)->isValid) {
            throw new \InvalidArgumentException('Image scoring requires valid bounded image data.');
        }

        if ($this->allowExternalPrivateMedia) {
            // Metadata minimization only, not anonymization. External use stays opt-in.
            $providerImage = $this->prepareProviderImage($imageBytes);
            if (null !== $providerImage) {
                $this->collectProviderResults($score, $providerImage);
            } else {
                $score->flags[] = 'provider_image_unavailable';
            }
        }

        // Provider annotations may be auxiliary evidence, but an average of
        // unrelated classifiers or a colour heuristic is not a calibrated
        // probability of a real fire. No verified local weights are installed.
        $score->decision = null === $score->googleVisionScore && null === $score->awsRekognitionScore && null === $score->hiveModerationScore
            ? 'not_assessed'
            : 'manual_review';
        $score->flags[] = 'no_calibrated_fire_model';

        return $score;
    }

    private function collectProviderResults(AggregatedScore $score, string $imageBytes): void
    {
        $deadline = hrtime(true) + $this->timeoutSeconds * 1_000_000_000;
        $pending = [];
        foreach ([
            'google' => [$this->googleCircuitBreaker, $this->canUseGoogleVision(...)],
            'aws' => [$this->awsCircuitBreaker, $this->canUseAwsRekognition(...)],
            'hive' => [$this->hiveCircuitBreaker, $this->canUseHiveModeration(...)],
        ] as $service => [$breaker, $canUse]) {
            $remaining = ($deadline - hrtime(true)) / 1_000_000_000;
            if ($remaining <= 0 || !$canUse()) {
                continue;
            }

            try {
                // Starting all requests before reading the responses lets the
                // transport multiplex them, independently of completion order.
                $response = match ($service) {
                    'google' => $this->requestGoogleVision($imageBytes, $remaining),
                    'aws' => $this->requestAwsRekognition($imageBytes, $remaining),
                    default => $this->requestHiveModeration($imageBytes, $remaining),
                };
                $pending[spl_object_id($response)] = [$response, $service, $breaker];
            } catch (\Throwable) {
                $this->recordProviderFailure($service, $breaker);
            }
        }

        if ([] === $pending) {
            return;
        }

        try {
            $remaining = ($deadline - hrtime(true)) / 1_000_000_000;
            if ($remaining <= 0) {
                return;
            }
            foreach ($this->httpClient->stream(array_column($pending, 0), $remaining) as $response => $chunk) {
                $id = spl_object_id($response);
                if (!isset($pending[$id])) {
                    continue;
                }
                [, $service, $breaker] = $pending[$id];

                try {
                    if ($chunk->isTimeout() || hrtime(true) >= $deadline) {
                        throw new \RuntimeException('Image scoring provider exceeded deadline.');
                    }
                    if (!$chunk->isLast()) {
                        continue;
                    }
                    $result = $response->toArray();
                    match ($service) {
                        'google' => $this->processGoogleVisionResult($score, $result),
                        'aws' => $this->processAwsRekognitionResult($score, $result),
                        default => $this->processHiveModerationResult($score, $result),
                    };
                    unset($pending[$id]);
                    $breaker->recordSuccess();
                } catch (\Throwable) {
                    unset($pending[$id]);
                    $response->cancel();
                    $this->recordProviderFailure($service, $breaker);
                }
            }
        } catch (\Throwable) {
            // All remaining responses are failed and cancelled below.
        } finally {
            // A transport-level interruption must not lose already parsed
            // annotations, nor let unfinished requests continue in background.
            foreach ($pending as [$response, $service, $breaker]) {
                $response->cancel();
                $this->recordProviderFailure($service, $breaker);
            }
        }
    }

    private function recordProviderFailure(string $service, CircuitBreakerInterface $breaker): void
    {
        $this->logger?->warning('ImageScoringService: {service} scoring failed', ['service' => $service]);
        $breaker->recordFailure();
    }

    private function prepareProviderImage(string $imageBytes): ?string
    {
        $image = @imagecreatefromstring($imageBytes);
        if (false === $image) {
            return null;
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1.0, 1536 / max($width, $height));
            if ($scale < 1.0) {
                $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
                if (false === $scaled) {
                    return null;
                }
                imagedestroy($image);
                $image = $scaled;
            }
            ob_start();

            try {
                $encoded = imagejpeg($image, null, 85);
                $bytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }

            return $encoded && is_string($bytes) && '' !== $bytes && strlen($bytes) <= 4_194_304 ? $bytes : null;
        } finally {
            imagedestroy($image);
        }
    }

    private function requestGoogleVision(string $imageBytes, float $remaining): ResponseInterface
    {
        return $this->httpClient->request('POST', $this->googleVisionEndpoint, [
            'headers' => ['X-Goog-Api-Key' => $this->googleVisionApiKey],
            'max_duration' => $remaining,
            'json' => [
                'requests' => [
                    [
                        'image' => ['content' => base64_encode($imageBytes)],
                        'features' => [
                            ['type' => 'LABEL_DETECTION', 'maxResults' => 20],
                            ['type' => 'SAFE_SEARCH_DETECTION'],
                            ['type' => 'OBJECT_LOCALIZATION', 'maxResults' => 20],
                        ],
                    ],
                ],
            ],
        ]);
    }

    private function requestAwsRekognition(string $imageBytes, float $remaining): ResponseInterface
    {
        if (1 !== preg_match('/^[a-z]{2}(?:-[a-z]+)+-[0-9]+$/D', $this->awsRekognitionRegion)) {
            throw new \InvalidArgumentException('Invalid AWS region.');
        }
        $uri = sprintf('https://rekognition.%s.amazonaws.com/', $this->awsRekognitionRegion);
        $body = json_encode([
            'Image' => ['Bytes' => base64_encode($imageBytes)],
            'MaxLabels' => 20,
            'MinConfidence' => 50,
        ], JSON_THROW_ON_ERROR);
        $request = new Request('POST', $uri, [
            'Content-Type' => 'application/x-amz-json-1.1',
            'X-Amz-Target' => 'RekognitionService.DetectLabels',
        ], $body);
        $signed = (new SignatureV4('rekognition', $this->awsRekognitionRegion))->signRequest(
            $request,
            new Credentials($this->awsRekognitionKey, $this->awsRekognitionSecret),
        );

        return $this->httpClient->request('POST', $uri, [
            'headers' => $signed->getHeaders(),
            'body' => $body,
            'max_duration' => $remaining,
        ]);
    }

    private function requestHiveModeration(string $imageBytes, float $remaining): ResponseInterface
    {
        // Never forward a user URL or a private storage URL.
        $media = new FormDataPart(['media' => new DataPart($imageBytes, 'image.jpg', 'image/jpeg')]);

        return $this->httpClient->request('POST', $this->hiveModerationApiUrl, [
            'headers' => array_merge($media->getPreparedHeaders()->toArray(), ['Authorization: Token '.$this->hiveModerationApiKey]),
            'body' => $media->bodyToIterable(),
            'max_duration' => $remaining,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function processGoogleVisionResult(AggregatedScore $score, array $data): void
    {
        $responses = $data['responses'] ?? null;
        if (!is_array($responses) || !isset($responses[0]) || !is_array($responses[0]) || isset($responses[0]['error'])) {
            throw new \UnexpectedValueException('Invalid Google Vision response.');
        }

        $response = $responses[0];
        if (!isset($response['labelAnnotations']) && !isset($response['safeSearchAnnotation'])) {
            throw new \UnexpectedValueException('Missing Google Vision annotations.');
        }
        $labels = [];
        $labelAnnotations = $response['labelAnnotations'] ?? [];
        if (!is_array($labelAnnotations)) {
            throw new \UnexpectedValueException('Invalid Google Vision annotations.');
        }
        foreach ($labelAnnotations as $label) {
            if (!is_array($label) || !is_string($label['description'] ?? null) || !is_numeric($label['score'] ?? null)) {
                throw new \UnexpectedValueException('Invalid Google Vision label.');
            }
            $scoreValue = (float) $label['score'];
            if (!is_finite($scoreValue) || $scoreValue < 0 || $scoreValue > 1 || '' === trim($label['description'])) {
                throw new \UnexpectedValueException('Invalid Google Vision confidence.');
            }
            $labels[] = ['name' => $label['description'], 'confidence' => $scoreValue];
        }

        $score->googleVisionLabels = $labels;

        $relevantLabels = array_filter($labels, static fn ($l) => $l['confidence'] >= 0.7);
        $score->googleVisionScore = \count($relevantLabels) > 0
            ? round(array_sum(array_column($relevantLabels, 'confidence')) / \count($relevantLabels), 4)
            : null;

        $safeSearch = $response['safeSearchAnnotation'] ?? [];

        if (!empty($safeSearch)) {
            $adult = $safeSearch['adult'] ?? 'UNKNOWN';
            $violence = $safeSearch['violence'] ?? 'UNKNOWN';

            if (\in_array($adult, ['LIKELY', 'VERY_LIKELY'], true)) {
                $score->flags[] = 'adult_content';
            }

            if (\in_array($violence, ['LIKELY', 'VERY_LIKELY'], true)) {
                $score->flags[] = 'violent_content';
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function processAwsRekognitionResult(AggregatedScore $score, array $data): void
    {
        $labels = [];
        $labelList = $data['Labels'] ?? null;
        if (!is_array($labelList)) {
            throw new \UnexpectedValueException('Missing AWS Rekognition labels.');
        }
        foreach ($labelList as $label) {
            if (!is_array($label) || !is_string($label['Name'] ?? null) || !is_numeric($label['Confidence'] ?? null)) {
                throw new \UnexpectedValueException('Invalid AWS Rekognition label.');
            }
            $confidence = (float) $label['Confidence'];
            if (!is_finite($confidence) || $confidence < 0 || $confidence > 100 || '' === trim($label['Name'])) {
                throw new \UnexpectedValueException('Invalid AWS Rekognition confidence.');
            }
            $labels[] = ['name' => $label['Name'], 'confidence' => $confidence / 100.0];
        }

        $score->awsRekognitionLabels = $labels;

        $relevantLabels = array_filter($labels, static fn ($l) => $l['confidence'] >= 0.7);
        $score->awsRekognitionScore = \count($relevantLabels) > 0
            ? round(array_sum(array_column($relevantLabels, 'confidence')) / \count($relevantLabels), 4)
            : null;
    }

    /** @param array<string, mixed> $data */
    private function processHiveModerationResult(AggregatedScore $score, array $data): void
    {
        $status = $data['status'] ?? null;
        if (!is_array($status) || [] === $status) {
            throw new \UnexpectedValueException('Missing Hive Moderation output.');
        }

        $classes = [];
        $flags = [];

        foreach ($status as $item) {
            $className = $item['response']['output'][0]['class'] ?? null;
            $rawScore = $item['response']['output'][0]['score'] ?? null;
            if (!is_string($className) || '' === trim($className) || !is_numeric($rawScore)) {
                throw new \UnexpectedValueException('Invalid Hive Moderation class.');
            }
            $classScore = (float) $rawScore;
            if (!is_finite($classScore) || $classScore < 0 || $classScore > 1) {
                throw new \UnexpectedValueException('Invalid Hive Moderation confidence.');
            }

            $classes[] = [
                'class' => $className,
                'score' => $classScore,
            ];

            if ($classScore > 0.7) {
                $flags[] = $className;
            }
        }

        $score->hiveModerationFlags = $flags;
        // The validated status is non-empty; every entry yields one class.
        $score->hiveModerationScore = round(array_sum(array_column($classes, 'score')) / \count($classes), 4);

        $nsfwScore = array_reduce($classes, static function (float $carry, array $class) {
            $nsfwClasses = ['general_nsfw', 'yes_nsfw', 'explicit_nudity', 'suggestive'];

            if (\in_array(strtolower($class['class']), $nsfwClasses, true)) {
                return max($carry, (float) $class['score']);
            }

            return $carry;
        }, 0.0);

        $score->hiveModerationNsfwScore = $nsfwScore;
    }

    private function canUseGoogleVision(): bool
    {
        return $this->allowExternalPrivateMedia && '' !== $this->googleVisionApiKey && $this->googleCircuitBreaker->isAvailable();
    }

    private function canUseAwsRekognition(): bool
    {
        return $this->allowExternalPrivateMedia && '' !== $this->awsRekognitionKey && '' !== $this->awsRekognitionSecret && $this->awsCircuitBreaker->isAvailable();
    }

    private function canUseHiveModeration(): bool
    {
        return $this->allowExternalPrivateMedia && '' !== $this->hiveModerationApiKey && $this->hiveCircuitBreaker->isAvailable();
    }
}
