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
