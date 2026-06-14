<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

class ReportStatusTest extends WebTestCase
{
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

    public function testItReturnsReportStatus(): void
    {
        $report = $this->createReport();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($report->getId()->toRfc4122(), $data['id']);
        $this->assertSame('pending', $data['status']);
        $this->assertSame('medium', $data['severity']);
    }

    public function testItReturnsCorrectStructureWithScores(): void
    {
        $report = $this->createReport([
            'technical_score' => 0.85,
            'ai_score'        => 0.72,
        ]);

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('scores', $data);
        $this->assertIsArray($data['scores']);
        $this->assertArrayHasKey('technical', $data['scores']);
        $this->assertArrayHasKey('ai', $data['scores']);
        $this->assertArrayHasKey('combined', $data['scores']);

        $this->assertSame(0.85, $data['scores']['technical']);
        $this->assertSame(0.72, $data['scores']['ai']);
        $this->assertSame(0.785, $data['scores']['combined']);
    }

    public function testItReturnsStatusPendingForNewReport(): void
    {
        $report = $this->createReport();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('pending', $data['status']);
    }

    public function testItReturnsNullScoresWhenNotSet(): void
    {
        $report = $this->createReport();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNull($data['scores']['technical']);
        $this->assertNull($data['scores']['ai']);
        $this->assertSame(0.0, $data['scores']['combined']);
    }

    public function testItReturnsAiLabelsWhenPresent(): void
    {
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'with_labels'));
        $report->setReportedLatitude(43.3623);
        $report->setReportedLongitude(-8.4115);
        $report->setSeverityLevel(SeverityLevel::HIGH);
        $report->setAiLabels(['smoke' => 0.95, 'fire' => 0.88, 'forest' => 0.76]);

        $em->persist($report);
        $em->flush();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('ai_labels', $data);
        $this->assertSame(['smoke' => 0.95, 'fire' => 0.88, 'forest' => 0.76], $data['ai_labels']);
    }

    public function testItReturnsZeroCombinedScoreWhenNoScoresSet(): void
    {
        $report = $this->createReport();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertNotNull($data['scores']['combined']);
        $this->assertEquals(0.0, $data['scores']['combined']);
    }

    public function testItIncludesTimestampsInResponse(): void
    {
        $report = $this->createReport();

        $client = static::createClient();
        $client->request('GET', "/api/reports/{$report->getId()->toRfc4122()}/status");

        $content = (string) $client->getResponse()->getContent();
        $data    = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('created_at', $data);
        $this->assertArrayHasKey('updated_at', $data);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['created_at']
        );

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[\+\-]\d{2}:\d{2}$/',
            $data['updated_at']
        );
    }
}
