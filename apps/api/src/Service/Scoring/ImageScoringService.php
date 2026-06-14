<?php

declare(strict_types=1);

namespace App\Service\Scoring;

use App\Service\CircuitBreakerService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

use function count;
use function in_array;
use function sprintf;

final class ImageScoringService implements ImageScoringServiceInterface
{
    private HttpClientInterface $httpClient;

    public function __construct(
        private readonly CircuitBreakerService $circuitBreaker,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $googleVisionApiKey = '',
        private readonly string $googleVisionEndpoint = 'https://vision.googleapis.com/v1/images:annotate',
        private readonly string $awsRekognitionKey = '',
        private readonly string $awsRekognitionSecret = '',
        private readonly string $awsRekognitionRegion = 'eu-west-1',
        private readonly string $hiveModerationApiKey = '',
        private readonly string $hiveModerationApiUrl = 'https://api.thehive.ai/api/v2/task/sync',
        private readonly int $timeoutSeconds = 45,
    ) {
        $this->httpClient = HttpClient::create([
            'timeout'      => $this->timeoutSeconds,
            'max_duration' => $this->timeoutSeconds,
        ]);
    }

    public function score(string $imageUrl): AggregatedScore
    {
        $score      = new AggregatedScore();
        $imageBytes = $this->fetchImageBytes($imageUrl);

        if ($imageBytes === null) {
            $this->logger?->error('ImageScoringService: failed to fetch image from URL: {url}', ['url' => $imageUrl]);

            return $score;
        }

        $scoringPromises           = [];
        $scoringPromises['google'] = $this->canUseGoogleVision()
            ? $this->scoreWithGoogleVisionAsync($imageBytes)
            : null;
        $scoringPromises['aws'] = $this->canUseAwsRekognition()
            ? $this->scoreWithAwsRekognitionAsync($imageBytes)
            : null;
        $scoringPromises['hive'] = $this->canUseHiveModeration()
            ? $this->scoreWithHiveModerationAsync($imageUrl)
            : null;

        foreach ($scoringPromises as $service => $promise) {
            if ($promise === null) {
                continue;
            }

            try {
                $result = $promise();

                match ($service) {
                    'google' => $this->processGoogleVisionResult($score, $result),
                    'aws'    => $this->processAwsRekognitionResult($score, $result),
                    'hive'   => $this->processHiveModerationResult($score, $result),
                    default  => null,
                };
            } catch (Throwable $e) {
                $this->logger?->warning('ImageScoringService: {service} scoring failed: {message}', [
                    'service' => $service,
                    'message' => $e->getMessage(),
                ]);

                match ($service) {
                    'google' => $this->circuitBreaker->recordFailure(),
                    'aws'    => $this->circuitBreaker->recordFailure(),
                    'hive'   => $this->circuitBreaker->recordFailure(),
                    default  => null,
                };
            }
        }

        $scoringServicesUnavailable = !$this->canUseGoogleVision() && !$this->canUseAwsRekognition() && !$this->canUseHiveModeration();

        if ($scoringServicesUnavailable || $score->getDecisionConfidence() < 0.3) {
            $this->logger?->info('ImageScoringService: using local fallback model');
            $localScore               = $this->runLocalModel($imageBytes);
            $score->usedLocalFallback = true;
            $score->localModelScore   = $localScore['score'];
            $score->localModelLabels  = $localScore['labels'];
        }

        $score->combinedScore = $score->getDecisionConfidence();
        $score->decision      = $this->determineDecision($score);

        return $score;
    }

    private function fetchImageBytes(string $imageUrl): ?string
    {
        try {
            $response   = $this->httpClient->request('GET', $imageUrl);
            $statusCode = $response->getStatusCode();

            if ($statusCode !== 200) {
                return null;
            }

            $content = $response->getContent(false);

            return $content !== '' ? $content : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function scoreWithGoogleVisionAsync(string $imageBytes): callable
    {
        return function () use ($imageBytes): array {
            $response = $this->httpClient->request('POST', $this->googleVisionEndpoint . '?key=' . $this->googleVisionApiKey, [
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

            $this->circuitBreaker->recordSuccess();

            return $response->toArray();
        };
    }

    private function scoreWithAwsRekognitionAsync(string $imageBytes): callable
    {
        return function () use ($imageBytes): array {
            $response = $this->httpClient->request('POST', sprintf(
                'https://rekognition.%s.amazonaws.com/',
                $this->awsRekognitionRegion
            ), [
                'headers' => [
                    'Content-Type' => 'application/x-amz-json-1.1',
                    'X-Amz-Target' => 'RekognitionService.DetectLabels',
                ],
                'body' => json_encode([
                    'Image'         => ['Bytes' => base64_encode($imageBytes)],
                    'MaxLabels'     => 20,
                    'MinConfidence' => 50,
                ]),
            ]);

            $this->circuitBreaker->recordSuccess();

            return $response->toArray();
        };
    }

    private function scoreWithHiveModerationAsync(string $imageUrl): callable
    {
        return function () use ($imageUrl): array {
            $response = $this->httpClient->request('POST', $this->hiveModerationApiUrl, [
                'headers' => [
                    'Authorization' => 'Token ' . $this->hiveModerationApiKey,
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'url' => $imageUrl,
                ],
            ]);

            $this->circuitBreaker->recordSuccess();

            return $response->toArray();
        };
    }

    private function processGoogleVisionResult(AggregatedScore $score, array $data): void
    {
        $responses = $data['responses'] ?? [];

        if (empty($responses)) {
            return;
        }

        $response = $responses[0];

        $labels           = [];
        $labelAnnotations = $response['labelAnnotations'] ?? [];

        foreach ($labelAnnotations as $label) {
            $labels[] = [
                'name'       => $label['description'],
                'confidence' => $label['score'],
            ];
        }

        $score->googleVisionLabels = $labels;

        $relevantLabels           = array_filter($labels, static fn ($l) => $l['confidence'] >= 0.7);
        $score->googleVisionScore = count($relevantLabels) > 0
            ? round(array_sum(array_column($relevantLabels, 'confidence')) / count($relevantLabels), 4)
            : 0.1;

        $safeSearch = $response['safeSearchAnnotation'] ?? [];

        if (!empty($safeSearch)) {
            $adult    = $safeSearch['adult'] ?? 'UNKNOWN';
            $violence = $safeSearch['violence'] ?? 'UNKNOWN';

            if (in_array($adult, ['LIKELY', 'VERY_LIKELY'], true)) {
                $score->flags[] = 'adult_content';
            }

            if (in_array($violence, ['LIKELY', 'VERY_LIKELY'], true)) {
                $score->flags[] = 'violent_content';
            }
        }
    }

    private function processAwsRekognitionResult(AggregatedScore $score, array $data): void
    {
        $labels    = [];
        $labelList = $data['Labels'] ?? [];

        foreach ($labelList as $label) {
            $labels[] = [
                'name'       => $label['Name'],
                'confidence' => $label['Confidence'] / 100.0,
            ];
        }

        $score->awsRekognitionLabels = $labels;

        $relevantLabels             = array_filter($labels, static fn ($l) => $l['confidence'] >= 0.7);
        $score->awsRekognitionScore = count($relevantLabels) > 0
            ? round(array_sum(array_column($relevantLabels, 'confidence')) / count($relevantLabels), 4)
            : 0.1;
    }

    private function processHiveModerationResult(AggregatedScore $score, array $data): void
    {
        $status = $data['status'] ?? [];

        if (empty($status)) {
            return;
        }

        $classes = [];
        $flags   = [];

        foreach ($status as $item) {
            $className  = $item['response']['output'][0]['class'] ?? 'unknown';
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
        $score->hiveModerationScore = count($classes) > 0
            ? round(array_sum(array_column($classes, 'score')) / count($classes), 4)
            : 0.1;

        $nsfwScore = array_reduce($classes, static function (float $carry, array $class) {
            $nsfwClasses = ['general_nsfw', 'yes_nsfw', 'explicit_nudity', 'suggestive'];

            if (in_array(strtolower($class['class']), $nsfwClasses, true)) {
                return max($carry, (float)$class['score']);
            }

            return $carry;
        }, 0.0);

        $score->hiveModerationNsfwScore = $nsfwScore;
    }

    /**
     * @return array{score: float, labels: list<array{name: string, confidence: float}>}
     */
    private function runLocalModel(string $imageBytes): array
    {
        $resource = @imagecreatefromstring($imageBytes);

        if ($resource === false) {
            return ['score' => 0.0, 'labels' => []];
        }

        $width  = imagesx($resource);
        $height = imagesy($resource);

        // Sample pixels at reduced resolution for performance
        $step   = max(1, (int) min($width, $height) / 50);
        $pixels = 0;
        $firePixels  = 0;
        $smokePixels = 0;

        for ($x = 0; $x < $width; $x += $step) {
            for ($y = 0; $y < $height; $y += $step) {
                $rgb = imagecolorat($resource, $x, $y);
                $r   = ($rgb >> 16) & 0xFF;
                $g   = ($rgb >> 8) & 0xFF;
                $b   = $rgb & 0xFF;

                // Fire detection: high red, moderate green, low blue
                // Orange/red/yellow flame colors
                if ($r > 180 && $g > 60 && $g < 180 && $b < 100 && $r > $g && $g > $b) {
                    $firePixels++;
                }

                // Smoke detection: gray tones (R≈G≈B, medium brightness)
                $avg = ($r + $g + $b) / 3;
                $variance = max(abs($r - $avg), abs($g - $avg), abs($b - $avg));
                if ($avg > 80 && $avg < 220 && $variance < 30) {
                    $smokePixels++;
                }

                $pixels++;
            }
        }

        imagedestroy($resource);

        $fireRatio  = $pixels > 0 ? $firePixels / $pixels : 0;
        $smokeRatio = $pixels > 0 ? $smokePixels / $pixels : 0;

        $labels = [];

        if ($fireRatio > 0.05) {
            $confidence = min(0.95, round($fireRatio * 10, 4));
            $labels[] = ['name' => 'fire', 'confidence' => $confidence];
        }

        if ($smokeRatio > 0.10) {
            $confidence = min(0.90, round($smokeRatio * 5, 4));
            $labels[] = ['name' => 'smoke', 'confidence' => $confidence];
        }

        if (empty($labels)) {
            $labels[] = ['name' => 'unrelated', 'confidence' => 0.80];
        }

        $score = count($labels) > 0
            ? round(array_sum(array_column($labels, 'confidence')) / count($labels), 4)
            : 0.0;

        return [
            'score'  => $score,
            'labels' => $labels,
        ];
    }

    private function determineDecision(AggregatedScore $score): string
    {
        if ($score->isExplicitContent()) {
            return 'rejected_explicit';
        }

        if ($score->hasSmokeOrFire()) {
            if ($score->getDecisionConfidence() > 0.8) {
                return 'high_confidence_fire';
            }

            if ($score->getDecisionConfidence() > 0.5) {
                return 'medium_confidence_fire';
            }

            return 'low_confidence_fire';
        }

        return 'no_fire_detected';
    }

    private function canUseGoogleVision(): bool
    {
        return $this->googleVisionApiKey !== '' && $this->circuitBreaker->isAvailable();
    }

    private function canUseAwsRekognition(): bool
    {
        return $this->awsRekognitionKey !== '' && $this->awsRekognitionSecret !== '' && $this->circuitBreaker->isAvailable();
    }

    private function canUseHiveModeration(): bool
    {
        return $this->hiveModerationApiKey !== '' && $this->circuitBreaker->isAvailable();
    }
}
