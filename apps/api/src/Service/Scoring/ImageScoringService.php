<?php

declare(strict_types=1);

namespace App\Service\Scoring;

use App\Service\CircuitBreakerService;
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
        private readonly CircuitBreakerService $circuitBreaker,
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

            try {
                $result = $promise();

                match ($service) {
                    'google' => $this->processGoogleVisionResult($score, $result),
                    'aws' => $this->processAwsRekognitionResult($score, $result),
                    default => $this->processHiveModerationResult($score, $result),
                };
            } catch (\Throwable) {
                $this->logger?->warning('ImageScoringService: {service} scoring failed', [
                    'service' => $service,
                ]);

                $this->circuitBreaker->recordFailure();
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

            $data = $response->toArray();
            $this->circuitBreaker->recordSuccess();

            return $data;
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

            $data = $response->toArray();
            $this->circuitBreaker->recordSuccess();

            return $data;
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

            $data = $response->toArray();
            $this->circuitBreaker->recordSuccess();

            return $data;
        };
    }

    /** @param array<string, mixed> $data */
    private function processGoogleVisionResult(AggregatedScore $score, array $data): void
    {
        $responses = $data['responses'] ?? [];

        if (empty($responses)) {
            return;
        }

        $response = $responses[0];

        $labels = [];
        $labelAnnotations = $response['labelAnnotations'] ?? [];

        foreach ($labelAnnotations as $label) {
            $labels[] = [
                'name' => $label['description'],
                'confidence' => $label['score'],
            ];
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
        $labelList = $data['Labels'] ?? [];

        foreach ($labelList as $label) {
            $labels[] = [
                'name' => $label['Name'],
                'confidence' => $label['Confidence'] / 100.0,
            ];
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
        $status = $data['status'] ?? [];

        if (empty($status)) {
            return;
        }

        $classes = [];
        $flags = [];

        foreach ($status as $item) {
            $className = $item['response']['output'][0]['class'] ?? 'unknown';
            $classScore = $item['response']['output'][0]['score'] ?? 0;

            $classes[] = [
                'class' => $className,
                'score' => $classScore,
            ];

            if ($classScore > 0.7) {
                $flags[] = $className;
            }
        }

        $score->hiveModerationFlags = $flags;
        $score->hiveModerationScore = \count($classes) > 0
            ? round(array_sum(array_column($classes, 'score')) / \count($classes), 4)
            : null;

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
        return $this->allowExternalPrivateMedia && '' !== $this->googleVisionApiKey && $this->circuitBreaker->isAvailable();
    }

    private function canUseAwsRekognition(): bool
    {
        return $this->allowExternalPrivateMedia && '' !== $this->awsRekognitionKey && '' !== $this->awsRekognitionSecret && $this->circuitBreaker->isAvailable();
    }

    private function canUseHiveModeration(): bool
    {
        return $this->allowExternalPrivateMedia && '' !== $this->hiveModerationApiKey && $this->circuitBreaker->isAvailable();
    }
}
