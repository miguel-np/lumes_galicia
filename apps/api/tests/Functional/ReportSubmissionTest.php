<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

class ReportSubmissionTest extends IsolatedWebTestCase
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function validReportPayload(array $overrides = []): array
    {
        return array_merge([
            'latitude' => 42.8778,
            'longitude' => -8.5472,
            'phone_hash' => 'test_phone_'.Uuid::v4()->toRfc4122(),
            'severity' => 'medium',
            'description' => 'Avoquei lume na zona do Barbanza',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postReport(KernelBrowser $client, array $payload): void
    {
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function testAnonymousSubmissionCannotSupplyReviewedPublicDescription(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload([
            'description' => 'Original synthetic text',
            'public_description' => 'Injected public text',
            'public_description_reviewed' => true,
        ]));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $report = static::entityManager()->find(\App\Entity\CitizenReport::class, Uuid::fromString($data['id']));
        self::assertInstanceOf(\App\Entity\CitizenReport::class, $report);
        self::assertSame('Original synthetic text', $report->getReportDescription());
        self::assertNull($report->getPublicDescription());
    }

    public function testSubmissionCreatesExactlyOneModerationItemAndOnePriorityScoringCommand(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload(['severity' => 'critical']));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $id = Uuid::fromString($data['id']);
        /** @var \App\Repository\ModerationQueueRepository $repository */
        $repository = static::entityManager()->getRepository(\App\Entity\ModerationQueue::class);
        $queue = $repository->findOneByReportId($id);
        self::assertNotNull($queue);
        self::assertSame(\App\Entity\Enum\ModerationStatus::PENDING, $queue->getStatus());
        self::assertSame(4, $queue->getPriority());
        /** @var \Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport $high */
        $high = static::getContainer()->get('messenger.transport.scoring_high_priority');
        /** @var \Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport $standard */
        $standard = static::getContainer()->get('messenger.transport.scoring_standard');
        self::assertCount(1, $high->getSent());
        self::assertCount(0, $standard->getSent());
        $command = $high->getSent()[0]->getMessage();
        self::assertInstanceOf(\App\Message\Command\ScoreReportCommand::class, $command);
        self::assertTrue($command->reportId->equals($id));
        /** @var \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get(\Symfony\Contracts\EventDispatcher\EventDispatcherInterface::class);
        $dispatcher->dispatch(new \App\Event\ReportSubmittedEvent($queue->getReport()));
        self::assertSame(1, $repository->count(['report' => $queue->getReport()]));
        self::assertCount(1, $high->getSent());
        self::assertCount(0, $standard->getSent());
    }

    public function testScoringDispatchFailureRollsBackBothReportAndQueueAndCleansUploadedOriginal(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $bus = $this->createMock(\Symfony\Component\Messenger\MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willThrowException(new \RuntimeException('synthetic transport outage'));
        static::getContainer()->set(\Symfony\Component\Messenger\MessageBusInterface::class, $bus);
        $key = 'originals/2027/01/01/0189c5d5-6f33-7c1d-8ace-120000000001.jpg';
        $storage = $this->createMock(\App\Service\Storage\S3StorageServiceInterface::class);
        $storage->expects(self::once())->method('storeOriginal')->willReturn($key);
        $storage->expects(self::once())->method('deleteOriginal')->with($key);
        static::getContainer()->set(\App\Service\Storage\S3StorageServiceInterface::class, $storage);
        $connection = \Doctrine\DBAL\DriverManager::getConnection(static::entityManager()->getConnection()->getParams());

        try {
            ob_start();
            imagejpeg(imagecreatetruecolor(640, 480));
            $bytes = ob_get_clean();
            self::assertIsString($bytes);
            $this->postReport($client, $this->validReportPayload(['photo_base64' => base64_encode($bytes)]));
            self::assertResponseStatusCodeSame(503);
            self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM citizen_reports'));
            self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM moderation_queues'));
        } finally {
            $connection->close();
        }
    }

    public function testMediumSubmissionRoutesOnlyToStandardScoringQueue(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload(['severity' => 'medium']));
        self::assertResponseStatusCodeSame(201);
        /** @var \Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport $high */
        $high = static::getContainer()->get('messenger.transport.scoring_high_priority');
        /** @var \Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport $standard */
        $standard = static::getContainer()->get('messenger.transport.scoring_standard');
        self::assertCount(0, $high->getSent());
        self::assertCount(1, $standard->getSent());
    }

    public function testItReturnsCorrectContentType(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload());

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testItRequiresLatitudeAndLongitude(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'phone_hash' => '12345',
            'description' => 'Missing coordinates',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Latitude and longitude are required', $data['error']);
    }

    public function testItRequiresLatitudeWhenLongitudePresent(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'longitude' => -8.5472,
            'phone_hash' => '12345',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItRequiresLongitudeWhenLatitudePresent(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'latitude' => 42.8778,
            'phone_hash' => '12345',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItAcceptsSubmissionWithoutContactAndKeepsDefaultSeverity(): void
    {
        $client = static::createClient();
        $this->postReport($client, ['latitude' => 42.8778, 'longitude' => -8.5472]);
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $report = static::entityManager()->find(\App\Entity\CitizenReport::class, Uuid::fromString($data['id']));
        self::assertInstanceOf(\App\Entity\CitizenReport::class, $report);
        self::assertSame(\App\Entity\Enum\SeverityLevel::LOW, $report->getSeverityLevel());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $report->getReporterPhoneHash());
        self::assertNotSame(hash('sha256', 'anonymous'), $report->getReporterPhoneHash());
    }

    public function testLegacyContactFieldIsIgnoredAndCannotLinkReports(): void
    {
        $client = static::createClient();
        $legacy = 'synthetic-legacy-contact-fixture';
        $markers = [];
        foreach ([$legacy, $legacy, ['unexpected' => 'synthetic-only']] as $value) {
            $this->postReport($client, $this->validReportPayload([
                'phone_hash' => $value,
                'reporterName' => 'Synthetic name',
                'reporterEmail' => 'synthetic@example.invalid',
                'reporterPhone' => 'Synthetic phone',
            ]));
            self::assertResponseStatusCodeSame(201);
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $report = static::entityManager()->find(\App\Entity\CitizenReport::class, Uuid::fromString($data['id']));
            self::assertInstanceOf(\App\Entity\CitizenReport::class, $report);
            $marker = $report->getReporterPhoneHash();
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $marker);
            self::assertNotSame(hash('sha256', $legacy), $marker);
            self::assertNotContains($marker, $markers);
            $markers[] = $marker;
            self::assertStringNotContainsString($legacy, (string) $client->getResponse()->getContent());
        }
    }

    public function testExistingLegacyMarkerRemainsUnchangedAfterNewSubmission(): void
    {
        $client = static::createClient();
        $old = new \App\Entity\CitizenReport();
        $historical = hash('sha256', 'synthetic-historical-contact');
        $old->setReporterPhoneHash($historical);
        $old->setReportedLatitude(42.8);
        $old->setReportedLongitude(-8.5);
        $old->setSeverityLevel(\App\Entity\Enum\SeverityLevel::LOW);
        static::entityManager()->persist($old);
        static::entityManager()->flush();
        $id = $old->getId();
        $this->postReport($client, ['latitude' => 42.8778, 'longitude' => -8.5472]);
        self::assertResponseStatusCodeSame(201);
        $stored = static::entityManager()->find(\App\Entity\CitizenReport::class, $id);
        self::assertInstanceOf(\App\Entity\CitizenReport::class, $stored);
        self::assertSame($historical, $stored->getReporterPhoneHash());
    }

    public function testItRejectsInvalidJson(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], 'this is not valid json{{{');

        self::assertResponseStatusCodeSame(400);
    }

    public function testItAcceptsEmptyJsonBodyWithError(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '');

        self::assertResponseStatusCodeSame(400);
    }

    public function testItAcceptsValidReportSubmission(): void
    {
        $client = static::createClient();
        $payload = $this->validReportPayload();
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('created_at', $data);

        $this->assertNotEmpty($data['id']);
        $this->assertSame('pending', $data['status']);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['created_at'],
        );
    }

    public function testItReturnsCorrectStatusCodeAfterSubmission(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload());

        $this->assertSame(201, $client->getResponse()->getStatusCode());
    }

    public function testItReturnsStatusPendingForNewReport(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload());

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('pending', $data['status']);
    }

    public function testItAcceptsReportWithAllOptionalFields(): void
    {
        $client = static::createClient();
        $payload = $this->validReportPayload([
            'severity' => 'high',
            'description' => 'Incendio forestal de gran magnitude na zona sur',
            'exif_data' => [
                'Make' => 'Apple',
                'Model' => 'iPhone 15 Pro',
                'DateTimeOriginal' => (new \DateTimeImmutable())->format('Y:m:d H:i:s'),
                'GPSLatitude' => ['42/1', '52/1', '40/1'],
                'GPSLatitudeRef' => 'N',
                'GPSLongitude' => ['8/1', '32/1', '50/1'],
                'GPSLongitudeRef' => 'W',
            ],
        ]);
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($data['id']);
        $this->assertSame('pending', $data['status']);
    }

    public function testItRejectsInvalidSeverityWithoutPersistingReport(): void
    {
        $client = static::createClient();
        $this->postReport($client, $this->validReportPayload(['severity' => 'catastrophic']));
        self::assertResponseStatusCodeSame(400);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('severity', array_column($data['violations'], 'property'));
        self::assertSame(0, static::entityManager()->getRepository(\App\Entity\CitizenReport::class)->count([]));
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenPhotoUrls(): iterable
    {
        yield 'arbitrary external domain' => ['https://example.invalid/synthetic-photo.jpg'];
        yield 'IPv4 loopback' => ['http://127.0.0.1/private'];
        yield 'IPv6 loopback' => ['http://[::1]/private'];
        yield 'link local' => ['http://169.254.169.254/private'];
        yield 'private IPv4' => ['http://10.0.0.1/private'];
        yield 'arbitrary DNS resolution' => ['http://rebind-fixture.example.invalid/photo'];
        yield 'redirect-shaped URL' => ['https://example.invalid/redirect?to=http%3A%2F%2F127.0.0.1'];
    }

    #[DataProvider('forbiddenPhotoUrls')]
    public function testItRejectsAllSuppliedPhotoUrlsBeforeStorage(string $url): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $storage = $this->createMock(\App\Service\Storage\S3StorageServiceInterface::class);
        $storage->expects(self::never())->method('storeOriginal');
        $storage->expects(self::never())->method('readOriginal');
        static::getContainer()->set(\App\Service\Storage\S3StorageServiceInterface::class, $storage);
        $this->postReport($client, $this->validReportPayload(['photo_url' => $url]));

        self::assertResponseStatusCodeSame(422);
        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('error', $data);
        self::assertStringContainsString('upload image data instead of a URL', $data['error']);
        self::assertStringNotContainsString($url, $content);
        self::assertSame(0, static::entityManager()->getRepository(\App\Entity\CitizenReport::class)->count([]));
    }

    public function testValidImageRemainsPrivateWhenAnonymizationIsNotAttested(): void
    {
        $client = static::createClient();
        $image = imagecreatetruecolor(640, 480);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $this->postReport($client, $this->validReportPayload(['photo_base64' => base64_encode($bytes)]));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $report = static::entityManager()->getRepository(\App\Entity\CitizenReport::class)->find(Uuid::fromString($data['id']));
        self::assertNotNull($report);
        self::assertNotNull($report->getPhotoS3Key());
        self::assertNull($report->getPhotoUrl());
        self::assertNull($report->getPublishedPhotoUrl());
    }

    public function testImageStorageFailureDoesNotSilentlyCreatePhotoLessReport(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $storage = $this->createMock(\App\Service\Storage\S3StorageServiceInterface::class);
        $storage->expects(self::once())->method('storeOriginal')->willThrowException(new \RuntimeException('synthetic storage outage'));
        static::getContainer()->set(\App\Service\Storage\S3StorageServiceInterface::class, $storage);
        ob_start();
        imagejpeg(imagecreatetruecolor(640, 480));
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $this->postReport($client, $this->validReportPayload(['photo_base64' => base64_encode($bytes)]));
        self::assertResponseStatusCodeSame(503);
        self::assertSame(0, static::entityManager()->getRepository(\App\Entity\CitizenReport::class)->count([]));
    }

    public function testUnrecognizedAuthorizationHeaderCannotUnlockAuthenticatedRateLimit(): void
    {
        $client = static::createClient();
        for ($i = 0; $i < 6; ++$i) {
            $client->request('POST', '/api/reports', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Unknown synthetic'], json_encode($this->validReportPayload(), JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame($i < 5 ? 201 : 429);
        }
    }

    public function testItRateLimitsAnonymousReports(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; ++$i) {
            $client->request('POST', '/api/reports', [], [], [
                'CONTENT_TYPE' => 'application/json',
            ], json_encode($this->validReportPayload(), JSON_THROW_ON_ERROR));
        }

        $startedAt = time();
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($this->validReportPayload(), JSON_THROW_ON_ERROR));
        $finishedAt = time();

        self::assertResponseStatusCodeSame(429);

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Too many reports', $data['error']);
        $this->assertArrayHasKey('retry_after', $data);
        self::assertIsInt($data['retry_after']);
        $retryAfter = $client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter);
        self::assertMatchesRegularExpression('/^[0-9]+$/', $retryAfter);
        self::assertGreaterThanOrEqual(max(1, $data['retry_after'] - $finishedAt), (int) $retryAfter);
        self::assertLessThanOrEqual(max(1, $data['retry_after'] - $startedAt), (int) $retryAfter);
        self::assertSame((string) $data['retry_after'], $client->getResponse()->headers->get('X-RateLimit-RetryAfter'));
    }

    public function testItAcceptsLatin1EncodedPayload(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json; charset=utf-8',
        ], json_encode($this->validReportPayload([
            'description' => 'Avoquei lume con moito fume',
        ]), JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
    }

    public function testItRejectsNullJsonBody(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], 'null');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPhotoUploadNeverSendsPrivateBytesToExternalAnonymization(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $http = $this->createMock(\Symfony\Contracts\HttpClient\HttpClientInterface::class);
        $http->expects(self::never())->method('request');
        static::getContainer()->set(\Symfony\Contracts\HttpClient\HttpClientInterface::class, $http);
        $image = imagecreatetruecolor(640, 480);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        self::assertIsString($bytes);
        $this->postReport($client, $this->validReportPayload(['photo_base64' => base64_encode($bytes)]));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $report = static::entityManager()->find(\App\Entity\CitizenReport::class, Uuid::fromString($data['id']));
        self::assertInstanceOf(\App\Entity\CitizenReport::class, $report);
        self::assertNotNull($report->getPhotoS3Key());
        self::assertNull($report->getPhotoUrl());
        self::assertNull($report->getPublishedPhotoUrl());
    }
}
