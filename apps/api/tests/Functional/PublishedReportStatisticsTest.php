<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;

final class PublishedReportStatisticsTest extends IsolatedWebTestCase
{
    private function report(SeverityLevel $severity, ValidationStatus $status, ?\DateTimeImmutable $published): void
    {
        $report = new CitizenReport();
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setReporterPhoneHash(hash('sha256', random_bytes(16)));
        $report->setSeverityLevel($severity);
        $report->setValidationStatus($status);
        $report->setPublishedAt($published);
        static::entityManager()->persist($report);
    }

    public function testStatisticsCountOnlyRecentlyPublishedValidatedReportsOnce(): void
    {
        $client = static::createClient();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->report(SeverityLevel::CRITICAL, ValidationStatus::VALIDATED, $now->modify('-1 hour'));
        $this->report(SeverityLevel::HIGH, ValidationStatus::VALIDATED, $now->modify('-2 hours'));
        $this->report(SeverityLevel::CRITICAL, ValidationStatus::VALIDATED, $now->modify('-2 days'));
        $this->report(SeverityLevel::MEDIUM, ValidationStatus::PENDING, $now->modify('-1 hour'));
        $this->report(SeverityLevel::LOW, ValidationStatus::REJECTED, $now->modify('-1 hour'));
        $this->report(SeverityLevel::MEDIUM, ValidationStatus::VALIDATED, null);
        $this->report(SeverityLevel::LOW, ValidationStatus::VALIDATED, $now->modify('+1 day'));
        static::entityManager()->flush();
        $client->request('GET', '/api/reports/statistics');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('published_reports', $data['metric']);
        self::assertSame(24, $data['window_hours']);
        self::assertSame(2, $data['total']);
        self::assertSame(['low' => 0, 'medium' => 0, 'high' => 1, 'critical' => 1], $data['by_severity']);
        self::assertStringNotContainsString('active_fires', (string) $client->getResponse()->getContent());
        self::assertSame(86400, (new \DateTimeImmutable($data['window_end']))->getTimestamp() - (new \DateTimeImmutable($data['window_start']))->getTimestamp());
    }

    public function testPublicationWindowDoesNotDependOnDatabaseSessionTimezone(): void
    {
        $client = static::createClient();
        $connection = static::entityManager()->getConnection();
        $connection->executeStatement("SET TIME ZONE 'Europe/Madrid'");
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->report(SeverityLevel::HIGH, ValidationStatus::VALIDATED, $now->modify('-30 minutes'));
        $this->report(SeverityLevel::LOW, ValidationStatus::VALIDATED, $now->modify('-24 hours -30 minutes'));
        static::entityManager()->flush();

        $client->request('GET', '/api/reports/statistics');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['low' => 0, 'medium' => 0, 'high' => 1, 'critical' => 0], $data['by_severity']);
    }

    public function testZeroIsReturnedOnlyForSuccessfulEmptyPublishedWindow(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/reports/statistics');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $data['total']);
        self::assertSame(['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0], $data['by_severity']);
    }
}
