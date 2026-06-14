<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class ReportSubmissionTest extends WebTestCase
{
    private function validReportPayload(array $overrides = []): array
    {
        return array_merge([
            'latitude'    => 42.8778,
            'longitude'   => -8.5472,
            'phone_hash'  => 'test_phone_' . Uuid::v4()->toRfc4122(),
            'severity'    => 'medium',
            'description' => 'Avoquei lume na zona do Barbanza',
        ], $overrides);
    }

    private function postReport(KernelBrowser $client, array $payload): void
    {
        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $kernel = static::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = $kernel->getContainer()->get(EntityManagerInterface::class);

        $em->createQuery('DELETE FROM App\Entity\ModerationQueue')->execute();
        $em->createQuery('DELETE FROM App\Entity\AuditEvent')->execute();
        $em->createQuery('DELETE FROM App\Entity\CitizenReport')->execute();
        $em->createQuery('DELETE FROM App\Entity\User')->execute();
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
            'phone_hash'   => '12345',
            'description'  => 'Missing coordinates',
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Latitude and longitude are required', $data['error']);
    }

    public function testItRequiresLatitudeWhenLongitudePresent(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'longitude'  => -8.5472,
            'phone_hash' => '12345',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItRequiresLongitudeWhenLatitudePresent(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'latitude'   => 42.8778,
            'phone_hash' => '12345',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testItRequiresPhoneHash(): void
    {
        $client = static::createClient();
        $this->postReport($client, [
            'latitude'  => 42.8778,
            'longitude' => -8.5472,
        ]);

        self::assertResponseStatusCodeSame(400);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('Phone hash is required', $data['error']);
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
        $client  = static::createClient();
        $payload = $this->validReportPayload();
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('id', $data);
        $this->assertArrayHasKey('status', $data);
        $this->assertArrayHasKey('created_at', $data);

        $this->assertNotEmpty($data['id']);
        $this->assertSame('pending', $data['status']);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['created_at']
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
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('pending', $data['status']);
    }

    public function testItAcceptsReportWithAllOptionalFields(): void
    {
        $client  = static::createClient();
        $payload = $this->validReportPayload([
            'severity'    => 'high',
            'description' => 'Incendio forestal de gran magnitude na zona sur',
            'exif_data'   => [
                'Make'             => 'Apple',
                'Model'            => 'iPhone 15 Pro',
                'DateTimeOriginal' => (new \DateTimeImmutable())->format('Y:m:d H:i:s'),
                'GPSLatitude'      => ['42/1', '52/1', '40/1'],
                'GPSLatitudeRef'   => 'N',
                'GPSLongitude'     => ['8/1', '32/1', '50/1'],
                'GPSLongitudeRef'  => 'W',
            ],
        ]);
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($data['id']);
        $this->assertSame('pending', $data['status']);
    }

    public function testItRejectsInvalidSeverityWithFallbackToLow(): void
    {
        $client  = static::createClient();
        $payload = $this->validReportPayload([
            'severity' => 'catastrophic',
        ]);
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(201);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($data['id']);

        $kernel = static::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = $kernel->getContainer()->get(EntityManagerInterface::class);

        $report = $em->getRepository(\App\Entity\CitizenReport::class)->find($data['id']);
        $this->assertNotNull($report);
        $this->assertSame('low', $report->getSeverityLevel()->value);
    }

    public function testItRejectsImageThatDoesNotMeetQualityRequirements(): void
    {
        $client  = static::createClient();
        $payload = $this->validReportPayload([
            'photo_url' => 'https://example.com/not-an-image.txt',
        ]);
        $this->postReport($client, $payload);

        self::assertResponseStatusCodeSame(422);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('Image does not meet quality requirements', $data['error']);
    }

    public function testItRateLimitsAnonymousReports(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; $i++) {
            $client->request('POST', '/api/reports', [], [], [
                'CONTENT_TYPE' => 'application/json',
            ], json_encode($this->validReportPayload(), JSON_THROW_ON_ERROR));
        }

        $client->request('POST', '/api/reports', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($this->validReportPayload(), JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(429);

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('error', $data);
        $this->assertSame('Too many reports', $data['error']);
        $this->assertArrayHasKey('retry_after', $data);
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
}
