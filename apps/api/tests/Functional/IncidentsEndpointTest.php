<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class IncidentsEndpointTest extends IsolatedWebTestCase
{
    private function createReport(
        EntityManagerInterface $em,
        SeverityLevel $severity = SeverityLevel::LOW,
        ValidationStatus $status = ValidationStatus::VALIDATED,
    ): CitizenReport {
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'phone_'.random_int(1000, 9999)));
        $report->setReportedLatitude(42.0 + (random_int(0, 100) / 100));
        $report->setReportedLongitude(-8.0 - (random_int(0, 100) / 100));
        $report->setSeverityLevel($severity);
        $report->setValidationStatus($status);
        $report->setReportDescription('Lume avistado na zona');

        $em->persist($report);
        $em->flush();

        return $report;
    }

    private function seedReports(EntityManagerInterface $em, int $count, SeverityLevel $severity, ValidationStatus $status): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $this->createReport($em, $severity, $status);
        }
    }

    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed>
     */
    private function getList(KernelBrowser $client, array $params = []): array
    {
        $queryString = [] !== $params ? '?'.http_build_query($params) : '';
        $client->request('GET', '/api/reports'.$queryString);

        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testItReturnsPaginatedList(): void
    {
        $client = static::createClient();
        $em = static::entityManager();

        $this->seedReports($em, 5, SeverityLevel::MEDIUM, ValidationStatus::VALIDATED);

        $data = $this->getList($client);

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/json');

        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('total', $data);
        $this->assertArrayHasKey('page', $data);
        $this->assertArrayHasKey('limit', $data);
        $this->assertArrayHasKey('totalPages', $data);

        $this->assertIsArray($data['items']);
        $this->assertGreaterThan(0, $data['total']);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPublicPagination(): iterable
    {
        yield 'zero page' => ['page=0'];
        yield 'negative page' => ['page=-1'];
        yield 'malformed page' => ['page=abc'];
        yield 'fractional page' => ['page=1.5'];
        yield 'overflowing page' => ['page=999999999999999999999999'];
        yield 'array page' => ['page%5B%5D=1'];
        yield 'zero limit' => ['limit=0'];
        yield 'negative limit' => ['limit=-1'];
        yield 'malformed limit' => ['limit=abc'];
        yield 'overflowing limit' => ['limit=999999999999999999999999'];
        yield 'array limit' => ['limit%5B%5D=1'];
        yield 'array contract' => ['contract%5B%5D=x'];
        yield 'array severity' => ['severity%5B%5D=x'];
        yield 'array status' => ['status%5B%5D=x'];
        yield 'array municipality' => ['municipality%5B%5D=x'];
        yield 'array province' => ['province%5B%5D=x'];
        yield 'array startDate' => ['startDate%5B%5D=x'];
        yield 'array endDate' => ['endDate%5B%5D=x'];
        yield 'array sortBy' => ['sortBy%5B%5D=x'];
        yield 'array sortOrder' => ['sortOrder%5B%5D=x'];
    }

    #[DataProvider('invalidPublicPagination')]
    public function testInvalidPublicPaginationIsRecoverable(string $query): void
    {
        $client = static::createClient();
        foreach (['1', '2'] as $contract) {
            $client->request('GET', '/api/reports?contract='.$contract.'&'.$query);
            self::assertResponseStatusCodeSame(400);
            self::assertResponseHeaderSame('content-type', 'application/json');
        }
    }

    public function testFarBeyondPublicPageIsEmptyWithoutAnUnboundedOffset(): void
    {
        $client = static::createClient();
        $this->createReport(static::entityManager());
        foreach (['1', '2'] as $contract) {
            $client->request('GET', '/api/reports?'.http_build_query(['contract' => $contract, 'page' => (string) PHP_INT_MAX, 'limit' => '101']));
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame([], $data['items']);
            self::assertSame(1, $data['totalPages']);
            self::assertSame(100, $data['limit']);
            self::assertSame(PHP_INT_MAX, $data['page']);
        }
    }

    public function testPublicPaginationKeepsStableOrderForIdenticalTimestamps(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $a = $this->createReport($em);
        $b = $this->createReport($em);
        $time = new \DateTimeImmutable('2026-03-29T12:00:00Z');
        $a->setCreatedAt($time);
        $b->setCreatedAt($time);
        $em->flush();
        $ids = [$a->getId()->toRfc4122(), $b->getId()->toRfc4122()];
        sort($ids, SORT_STRING);
        $first = $this->getList($client, ['contract' => '2', 'page' => '1', 'limit' => '1']);
        self::assertResponseIsSuccessful();
        $second = $this->getList($client, ['contract' => '2', 'page' => '2', 'limit' => '1']);
        self::assertResponseIsSuccessful();
        self::assertSame($ids, [$first['items'][0]['id'], $second['items'][0]['id']]);
    }

    public function testItFiltersBySeverity(): void
    {
        $client = static::createClient();
        $em = static::entityManager();

        $this->seedReports($em, 3, SeverityLevel::LOW, ValidationStatus::VALIDATED);
        $this->seedReports($em, 2, SeverityLevel::HIGH, ValidationStatus::VALIDATED);

        $data = $this->getList($client, ['severity' => 'bajo']);

        self::assertResponseStatusCodeSame(200);

        foreach ($data['items'] as $item) {
            $this->assertSame('bajo', $item['severity']);
        }
    }

    public function testCanonicalContractFiltersEverySeverityWithoutExposingPrivateStates(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        foreach (SeverityLevel::cases() as $severity) {
            $this->createReport($em, $severity, ValidationStatus::VALIDATED);
            $this->createReport($em, $severity, ValidationStatus::PENDING);
            $this->createReport($em, $severity, ValidationStatus::REJECTED);
        }
        foreach (SeverityLevel::cases() as $severity) {
            $data = $this->getList($client, ['contract' => '2', 'severity' => $severity->value, 'status' => 'validated']);
            self::assertResponseStatusCodeSame(200);
            self::assertSame(1, $data['total']);
            self::assertSame($severity->value, $data['items'][0]['severity']);
            self::assertSame('validated', $data['items'][0]['status']);
        }

        foreach (['unknown', 'extremo', 'bajo'] as $severity) {
            $data = $this->getList($client, ['contract' => '2', 'severity' => $severity]);
            self::assertResponseStatusCodeSame(400);
            self::assertArrayNotHasKey('items', $data);
        }
        foreach (['pending', 'rejected', 'verificado'] as $status) {
            $data = $this->getList($client, ['contract' => '2', 'status' => $status]);
            self::assertResponseStatusCodeSame(400);
            self::assertArrayNotHasKey('items', $data);
        }
    }

    public function testLegacyContractRetainsItsDocumentedAliases(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $this->createReport($em, SeverityLevel::CRITICAL);
        $this->createReport($em, SeverityLevel::HIGH);
        foreach (['extremo', 'critico'] as $severity) {
            $data = $this->getList($client, ['severity' => $severity, 'status' => 'verificado']);
            self::assertResponseStatusCodeSame(200);
            self::assertSame(1, $data['total']);
            self::assertSame('critico', $data['items'][0]['severity']);
            self::assertSame('verificado', $data['items'][0]['status']);
        }
        $this->getList($client, ['contract' => 'unexpected']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItFiltersByStatus(): void
    {
        $client = static::createClient();
        $em = static::entityManager();

        $this->seedReports($em, 2, SeverityLevel::LOW, ValidationStatus::VALIDATED);
        $this->seedReports($em, 2, SeverityLevel::LOW, ValidationStatus::PENDING);

        $data = $this->getList($client, ['status' => 'verificado']);

        self::assertResponseStatusCodeSame(200);

        foreach ($data['items'] as $item) {
            $this->assertSame('verificado', $item['status']);
        }
    }

    public function testPrivateStatesCannotBeQueriedPublicly(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $this->seedReports($em, 1, SeverityLevel::LOW, ValidationStatus::VALIDATED);
        $this->seedReports($em, 1, SeverityLevel::LOW, ValidationStatus::PENDING);
        $this->seedReports($em, 1, SeverityLevel::LOW, ValidationStatus::REJECTED);
        foreach (['pendiente', 'rechazado', 'unknown'] as $status) {
            $data = $this->getList($client, ['status' => $status]);
            self::assertResponseStatusCodeSame(400);
            self::assertArrayNotHasKey('items', $data);
        }
        $data = $this->getList($client);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $data['total']);
        self::assertSame('verificado', $data['items'][0]['status']);
    }

    public function testOriginalImageIsNeverUsedAsPublicFallback(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $report = $this->createReport($em, SeverityLevel::LOW, ValidationStatus::VALIDATED);
        $report->setPhotoUrl('https://example.invalid/synthetic-private-original.jpg');
        $em->flush();
        $data = $this->getList($client);
        self::assertResponseStatusCodeSame(200);
        self::assertNull($data['items'][0]['photoUrl']);
    }

    public function testItRespectsLimitParam(): void
    {
        $client = static::createClient();
        $em = static::entityManager();

        $this->seedReports($em, 10, SeverityLevel::LOW, ValidationStatus::VALIDATED);

        $data = $this->getList($client, ['limit' => '5']);

        self::assertResponseStatusCodeSame(200);

        $this->assertLessThanOrEqual(5, count($data['items']));
        $this->assertSame(5, (int) $data['limit']);
    }

    public function testItReturnsEmptyListWhenNoData(): void
    {
        $client = static::createClient();

        $data = $this->getList($client);

        self::assertResponseStatusCodeSame(200);

        $this->assertIsArray($data['items']);
        $this->assertEmpty($data['items']);
        $this->assertSame(0, $data['total']);
    }
}
