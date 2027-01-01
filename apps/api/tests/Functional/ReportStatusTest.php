<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class ReportStatusTest extends IsolatedWebTestCase
{
    /**
     * @param array<string, mixed> $overrides
     */
    private function createReport(array $overrides = []): CitizenReport
    {
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = new CitizenReport();
        $report->setReporterPhoneHash($overrides['phone_hash'] ?? hash('sha256', 'test_phone'));
        $report->setReportedLatitude($overrides['latitude'] ?? 42.8778);
        $report->setReportedLongitude($overrides['longitude'] ?? -8.5472);
        $report->setSeverityLevel($overrides['severity'] ?? SeverityLevel::MEDIUM);
        $report->setValidationStatus($overrides['status'] ?? ValidationStatus::VALIDATED);

        if (isset($overrides['description'])) {
            $report->setReportDescription($overrides['description']);
        }

        if (isset($overrides['technical_score'])) {
            $report->setTechnicalScore($overrides['technical_score']);
        }

        if (isset($overrides['ai_score'])) {
            $report->setAiScore($overrides['ai_score']);
        }

        $em->persist($report);
        $em->flush();

        return $report;
    }

    public function testItReturnsNotFoundForNonexistentId(): void
    {
        $client = static::createClient();
        $bogusId = Uuid::v7()->toRfc4122();

        $client->request('GET', "/api/reports/{$bogusId}/status");

        self::assertResponseStatusCodeSame(404);
    }

    public function testItReturnsNotFoundForInvalidUuidFormat(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/reports/not-a-valid-uuid/status');

        self::assertResponseStatusCodeSame(404);
    }

    public function testPrivateStatesAreIndistinguishableFromMissingReports(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $pending = $this->createReport(['status' => ValidationStatus::PENDING]);
        $rejected = $this->createReport();
        $rejected->setValidationStatus(ValidationStatus::REJECTED);
        $em->flush();
        $missing = Uuid::v7()->toRfc4122();
        $client->request('GET', "/api/reports/{$missing}/status");
        self::assertResponseStatusCodeSame(404);
        $missingBody = $client->getResponse()->getContent();

        foreach ([$pending, $rejected] as $privateReport) {
            $client->request('GET', "/api/reports/{$privateReport->getId()->toRfc4122()}/status");
            self::assertResponseStatusCodeSame(404);
            self::assertSame($missingBody, $client->getResponse()->getContent());
            self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        }
    }

    public function testValidatedDetailNeverExposesInternalEvidence(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $report = $this->createReport(['technical_score' => 0.85, 'ai_score' => 0.72]);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $report->setPublishedAt(new \DateTimeImmutable());
        $report->setAiLabels(['synthetic_private_evidence' => 0.95]);
        $report->setReportedLatitude(42.877824);
        $report->setReportedLongitude(-8.547268);
        $em->flush();

        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('validated', $data['status']);
        self::assertSame('medium', $data['severity']);
        self::assertSame(['id', 'status', 'severity', 'municipality', 'province', 'location_source', 'created_at', 'updated_at'], array_keys($data));
        self::assertStringNotContainsString('synthetic_private_evidence', (string) $client->getResponse()->getContent());
    }

    public function testItReturnsReportStatus(): void
    {
        $client = static::createClient();
        $report = $this->createReport();

        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($report->getId()->toRfc4122(), $data['id']);
        $this->assertSame('validated', $data['status']);
        $this->assertSame('medium', $data['severity']);
    }

    public function testNewPendingReportHasNoPublicStatus(): void
    {
        $client = static::createClient();
        $report = $this->createReport(['status' => ValidationStatus::PENDING]);
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");
        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Report not found'], json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testUnassessedReportDoesNotExposeInventedZeroScore(): void
    {
        $client = static::createClient();
        $report = $this->createReport();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");
        self::assertResponseStatusCodeSame(200);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('scores', $data);
        self::assertArrayNotHasKey('ai_labels', $data);
    }

    public function testGlobalLimitAlsoAppliesToDirectStatusLookup(): void
    {
        $ip = '198.18.250.254';
        $client = static::createClient([], ['REMOTE_ADDR' => $ip]);
        $report = $this->createReport();
        $limiter = static::getContainer()->get('limiter.api_global');
        self::assertInstanceOf(\Symfony\Component\RateLimiter\RateLimiterFactory::class, $limiter);
        self::assertTrue($limiter->create($ip)->consume(1000)->isAccepted());

        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");
        self::assertResponseStatusCodeSame(429);
        self::assertSame(['error' => 'Too many requests'], json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testItIncludesTimestampsInResponse(): void
    {
        $client = static::createClient();
        $report = $this->createReport();

        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('created_at', $data);
        $this->assertArrayHasKey('updated_at', $data);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['created_at'],
        );

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['updated_at'],
        );
    }
}
