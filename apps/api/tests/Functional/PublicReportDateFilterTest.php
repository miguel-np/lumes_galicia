<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use PHPUnit\Framework\Attributes\DataProvider;

final class PublicReportDateFilterTest extends IsolatedWebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function invalidRanges(): iterable
    {
        yield 'malformed start' => ['startDate=not-a-date'];
        yield 'impossible calendar date' => ['endDate=2026-02-31'];
        yield 'year zero' => ['startDate=0000-01-01'];
        yield 'invalid explicit timezone' => ['endDate=2026-03-29T12%3A00%3A00%2B24%3A00'];
        yield 'relative expression' => ['startDate=tomorrow'];
        yield 'reversed day range' => ['startDate=2026-04-02&endDate=2026-04-01'];
    }

    #[DataProvider('invalidRanges')]
    public function testInvalidRangeReturnsClientError(string $query): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/reports?'.$query);
        self::assertResponseStatusCodeSame(400);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    private function reportAt(string $instant): string
    {
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', random_bytes(16)));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.5);
        $report->setSeverityLevel(SeverityLevel::MEDIUM);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $report->setCreatedAt(new \DateTimeImmutable($instant));
        static::entityManager()->persist($report);

        return $report->getId()->toRfc4122();
    }

    public function testCalendarDayIncludesLocalMiddayAndBothDstBoundaries(): void
    {
        $client = static::createClient();
        $this->reportAt('2026-03-28T22:59:59Z');
        $start = $this->reportAt('2026-03-28T23:00:00Z');
        $midday = $this->reportAt('2026-03-29T12:00:00Z');
        $end = $this->reportAt('2026-03-29T21:59:59Z');
        $this->reportAt('2026-03-29T22:00:00Z');
        static::entityManager()->flush();

        $client->request('GET', '/api/reports?startDate=2026-03-29&endDate=2026-03-29');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(3, $data['total']);
        self::assertEqualsCanonicalizing([$start, $midday, $end], array_column($data['items'], 'id'));
    }

    public function testExplicitTimestampRetainsInclusiveInstant(): void
    {
        $client = static::createClient();
        $expected = $this->reportAt('2026-03-29T12:00:00Z');
        $this->reportAt('2026-03-29T12:00:01Z');
        static::entityManager()->flush();
        $client->request('GET', '/api/reports?startDate=2026-03-29T14%3A00%3A00%2B02%3A00&endDate=2026-03-29T14%3A00%3A00%2B02%3A00');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([$expected], array_column($data['items'], 'id'));
    }
}
