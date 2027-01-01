<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Scoring;

use App\Service\CircuitBreakerInterface;
use App\Service\Scoring\ImageScoringService;
use App\Service\Validation\ResolutionValidationService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ImageScoringSecurityTest extends TestCase
{
    public function testPrivateMediaDoesNotLeaveLocalProcessByDefault(): void
    {
        $calls = 0;
        $http = new MockHttpClient(static function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse('{}');
        });
        $service = new ImageScoringService($this->availableBreaker(), $this->availableBreaker(), $this->availableBreaker(), new ResolutionValidationService(), googleVisionApiKey: 'synthetic', hiveModerationApiKey: 'synthetic', httpClient: $http);
        $score = $service->scoreBytes($this->jpeg());
        self::assertFalse($score->usedLocalFallback);
        self::assertNull($score->localModelScore);
        self::assertNull($score->localModelLabels);
        self::assertNull($score->combinedScore);
        self::assertSame('not_assessed', $score->decision);
        self::assertSame(0, $calls);
    }

    public function testUrlIsRejectedAsImageDataEvenWithExternalModeEnabled(): void
    {
        $http = new MockHttpClient(static function (): MockResponse {
            self::fail('Arbitrary destination requested.');
        });
        $service = new ImageScoringService($this->availableBreaker(), $this->availableBreaker(), $this->availableBreaker(), new ResolutionValidationService(), allowExternalPrivateMedia: true, httpClient: $http);
        $this->expectException(\InvalidArgumentException::class);
        $service->scoreBytes('http://127.0.0.1/private');
    }

    public function testExplicitlyEnabledHiveReceivesMultipartBytesAtConfiguredEndpoint(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return new MockResponse('{"status":[]}');
        });
        $service = new ImageScoringService($this->availableBreaker(), $this->availableBreaker(), $this->availableBreaker(), new ResolutionValidationService(), hiveModerationApiKey: 'synthetic', allowExternalPrivateMedia: true, httpClient: $http);
        $score = $service->scoreBytes($this->jpeg());
        self::assertNull($score->combinedScore);
        self::assertSame('not_assessed', $score->decision);
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0][0]);
        self::assertSame('https://api.thehive.ai/api/v2/task/sync', $requests[0][1]);
        /** @var list<string> $headers */
        $headers = $requests[0][2]['headers'];
        self::assertStringContainsString('multipart/form-data', strtolower(implode("\n", $headers)));
    }

    public function testMalformedProviderResponseDoesNotRecordSuccessOrContaminateOtherBreaker(): void
    {
        $google = $this->createMock(CircuitBreakerInterface::class);
        $google->method('isAvailable')->willReturn(true);
        $google->expects(self::once())->method('recordSuccess');
        $google->expects(self::never())->method('recordFailure');
        $aws = $this->createMock(CircuitBreakerInterface::class);
        $aws->expects(self::never())->method('isAvailable');
        $hive = $this->createMock(CircuitBreakerInterface::class);
        $hive->method('isAvailable')->willReturn(true);
        $hive->expects(self::never())->method('recordSuccess');
        $hive->expects(self::once())->method('recordFailure');

        $http = new MockHttpClient([
            new MockResponse('{"responses":[{"labelAnnotations":[{"description":"synthetic label","score":0.85}]}]}'),
            new MockResponse('{"status":[]}'),
        ]);
        $service = new ImageScoringService($google, $aws, $hive, new ResolutionValidationService(), googleVisionApiKey: 'synthetic', hiveModerationApiKey: 'synthetic', allowExternalPrivateMedia: true, httpClient: $http);
        $score = $service->scoreBytes($this->jpeg());
        self::assertSame(0.85, $score->googleVisionScore);
        self::assertNull($score->hiveModerationScore);
        self::assertNull($score->combinedScore);
        self::assertSame('manual_review', $score->decision);
    }

    public function testAllConfiguredProvidersStartBeforeResponseConsumption(): void
    {
        $events = [];
        $requestDetails = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$events, &$requestDetails): MockResponse {
            $provider = str_contains($url, 'googleapis.com') ? 'google' : (str_contains($url, 'amazonaws.com') ? 'aws' : 'hive');
            $events[] = 'request_'.$provider;
            $requestDetails[$provider] = $options;
            $body = (static function () use (&$events, $provider): \Generator {
                $events[] = 'body_'.$provider;
                yield match ($provider) {
                    'google' => '{"responses":[{"labelAnnotations":[{"description":"synthetic","score":0.85}]}]}',
                    'aws' => '{"Labels":[{"Name":"synthetic","Confidence":90}]}',
                    default => '{"status":[{"response":{"output":[{"class":"synthetic","score":0.95}]}}]}',
                };
            })();

            return new MockResponse($body);
        });
        $service = new ImageScoringService(
            $this->availableBreaker(), $this->availableBreaker(), $this->availableBreaker(), new ResolutionValidationService(),
            googleVisionApiKey: 'fixture-google',
            awsRekognitionKey: 'fixture-aws',
            awsRekognitionSecret: 'fixture-secret',
            hiveModerationApiKey: 'fixture-hive',
            allowExternalPrivateMedia: true,
            httpClient: $http,
        );
        $jpeg = $this->jpeg();
        $comment = 'private-test-metadata';
        $jpeg = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2);
        $score = $service->scoreBytes($jpeg);

        self::assertSame(['request_google', 'request_aws', 'request_hive'], array_slice($events, 0, 3));
        self::assertSame(0.85, $score->googleVisionScore);
        self::assertSame(0.9, $score->awsRekognitionScore);
        self::assertSame(0.95, $score->hiveModerationScore);
        self::assertNull($score->combinedScore);
        self::assertSame('manual_review', $score->decision);
        /** @var list<string> $googleHeaders */
        $googleHeaders = $requestDetails['google']['headers'];
        self::assertStringContainsString('x-goog-api-key: fixture-google', strtolower(implode("\n", $googleHeaders)));
        /** @var list<string> $awsHeaders */
        $awsHeaders = $requestDetails['aws']['headers'];
        self::assertStringContainsString('AWS4-HMAC-SHA256 Credential=fixture-aws/', implode("\n", $awsHeaders));
        self::assertStringNotContainsString('fixture-secret', implode("\n", $awsHeaders));
        /** @var string $googleBody */
        $googleBody = $requestDetails['google']['body'];
        $payload = json_decode($googleBody, true, flags: JSON_THROW_ON_ERROR);
        $sentBytes = base64_decode($payload['requests'][0]['image']['content'], true);
        self::assertIsString($sentBytes);
        self::assertStringNotContainsString($comment, $sentBytes);
        self::assertNotSame($jpeg, $sentBytes);
        $metadata = getimagesizefromstring($sentBytes);
        self::assertIsArray($metadata);
        self::assertSame(IMAGETYPE_JPEG, $metadata[2]);
    }

    public function testTimeoutDoesNotPreventIndependentProviderSuccess(): void
    {
        $google = $this->createMock(CircuitBreakerInterface::class);
        $google->method('isAvailable')->willReturn(true);
        $google->expects(self::never())->method('recordSuccess');
        $google->expects(self::once())->method('recordFailure');
        $hive = $this->createMock(CircuitBreakerInterface::class);
        $hive->method('isAvailable')->willReturn(true);
        $hive->expects(self::once())->method('recordSuccess');
        $hive->expects(self::never())->method('recordFailure');
        $http = new MockHttpClient([
            new MockResponse((static function (): \Generator {
                yield '';
                yield '{}';
            })()),
            new MockResponse('{"status":[{"response":{"output":[{"class":"synthetic","score":0.9}]}}]}'),
        ]);
        $service = new ImageScoringService($google, $this->availableBreaker(), $hive, new ResolutionValidationService(), googleVisionApiKey: 'fixture', hiveModerationApiKey: 'fixture', allowExternalPrivateMedia: true, httpClient: $http);
        $score = $service->scoreBytes($this->jpeg());
        self::assertNull($score->googleVisionScore);
        self::assertSame(0.9, $score->hiveModerationScore);
        self::assertNull($score->combinedScore);
    }

    private function availableBreaker(): CircuitBreakerInterface
    {
        $breaker = $this->createMock(CircuitBreakerInterface::class);
        $breaker->method('isAvailable')->willReturn(true);

        return $breaker;
    }

    private function jpeg(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(640, 480));
        $image = ob_get_clean();
        self::assertIsString($image);

        return $image;
    }
}
