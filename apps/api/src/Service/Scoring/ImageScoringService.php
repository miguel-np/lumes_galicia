<?php

declare(strict_types=1);

namespace App\Service\Scoring;

use App\Service\CircuitBreakerInterface;
use App\Service\Validation\ResolutionValidationServiceInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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
        $this->httpClient = ($httpClient ?? HttpClient::create())->withOptions([
            'timeout' => $this->timeoutSeconds,
            'max_duration' => $this->timeoutSeconds,
            'max_redirects' => 0,
        ]);
    }

    public function scoreBytes(string $imageBytes): AggregatedScore
    {
        $score = new AggregatedScore();
        if (!$this->resolutionValidator->validate($imageBytes)->isValid) {
            throw new \InvalidArgumentException('Image scoring requires valid bounded image data.');
        }

        $scoringPromises = [];
        $scoringPromises['google'] = $this->canUseGoogleVision()
            ? $this->scoreWithGoogleVisionAsync($imageBytes)
            : null;
        $scoringPromises['aws'] = $this->canUseAwsRekognition()
            ? $this->scoreWithAwsRekognitionAsync($imageBytes)
            : null;
        $scoringPromises['hive'] = $this->canUseHiveModeration()
            ? $this->scoreWithHiveModerationAsync($imageBytes)
            : null;

        foreach ($scoringPromises as $service => $promise) {
            if (null === $promise) {
                continue;
            }

            $breaker = match ($service) {
                'google' => $this->googleCircuitBreaker,
                'aws' => $this->awsCircuitBreaker,
                default => $this->hiveCircuitBreaker,
            };

            try {
                $result = $promise();

                match ($service) {
                    'google' => $this->processGoogleVisionResult($score, $result),
                    'aws' => $this->processAwsRekognitionResult($score, $result),
                    default => $this->processHiveModerationResult($score, $result),
                };
                $breaker->recordSuccess();
            } catch (\Throwable) {
                $this->logger?->warning('ImageScoringService: {service} scoring failed', [
                    'service' => $service,
                ]);

                $breaker->recordFailure();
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

    private function scoreWithGoogleVisionAsync(string $imageBytes): callable
    {
        return function () use ($imageBytes): array {
            $response = $this->httpClient->request('POST', $this->googleVisionEndpoint.'?key='.$this->googleVisionApiKey, [
                'json' => [
                    'requests' => [
                        [
                            'image' => [
                                'content' => base64_encode($imageBytes),
                            ],
                            'features' => [
                                ['type' => 'LABEL_DETECTION', 'maxResults' => 20],
                                ['type' => 'SAFE_SEARCH_DETECTION'],
                                ['type' => 'OBJECT_LOCALIZATION', 'maxResults' => 20],
                            ],
                        ],
                    ],
                ],
            ]);

            return $response->toArray();
        };
    }

    private function scoreWithAwsRekognitionAsync(string $imageBytes): callable
    {
        return function () use ($imageBytes): array {
            $response = $this->httpClient->request('POST', \sprintf(
                'https://rekognition.%s.amazonaws.com/',
                $this->awsRekognitionRegion,
            ), [
                'headers' => [
                    'Content-Type' => 'application/x-amz-json-1.1',
                    'X-Amz-Target' => 'RekognitionService.DetectLabels',
                ],
                'body' => json_encode([
                    'Image' => ['Bytes' => base64_encode($imageBytes)],
                    'MaxLabels' => 20,
                    'MinConfidence' => 50,
                ]),
            ]);

            return $response->toArray();
        };
    }

    private function scoreWithHiveModerationAsync(string $imageBytes): callable
    {
        return function () use ($imageBytes): array {
            // Hive's model-only API accepts a multipart media upload. Never forward a user URL or a private storage URL.
            $metadata = getimagesizefromstring($imageBytes);
            if (false === $metadata) {
                throw new \InvalidArgumentException('Cannot determine validated image format.');
            }
            $media = new FormDataPart(['media' => new DataPart($imageBytes, 'image.'.image_type_to_extension($metadata[2], false), $metadata['mime'])]);
            $response = $this->httpClient->request('POST', $this->hiveModerationApiUrl, [
                'headers' => array_merge($media->getPreparedHeaders()->toArray(), ['Authorization: Token '.$this->hiveModerationApiKey]),
                'body' => $media->bodyToIterable(),
            ]);

            return $response->toArray();
        };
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
