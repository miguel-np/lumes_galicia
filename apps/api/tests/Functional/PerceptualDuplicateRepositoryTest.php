<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;

final class PerceptualDuplicateRepositoryTest extends IsolatedWebTestCase
{
    private function report(?string $hash, string $age = '-1 hour', float $lat = 42.88, float $lng = -8.54): CitizenReport
    {
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic-only'));
        $report->setReportedLatitude($lat);
        $report->setReportedLongitude($lng);
        $report->setPerceptualHash($hash);
        $report->setCreatedAt(new \DateTimeImmutable($age));
        $em = static::entityManager();
        $em->persist($report);
        $em->flush();

        return $report;
    }

    public function testExistingSearchActuallyAppliesHashAndTimeLimits(): void
    {
        static::createClient();
        $hash = str_repeat('a', 64);
        $exact = $this->report($hash);
        $similar = $this->report('b'.substr($hash, 1));
        $this->report(str_repeat('5', 64));
        $this->report($hash, '-73 hours');
        $this->report(null);
        $this->report(str_repeat('g', 64));
        $repository = static::entityManager()->getRepository(CitizenReport::class);

        $matches = $repository->findDuplicatesByPerceptualHash($hash, 1);
        $ids = array_map(static fn (CitizenReport $report): string => $report->getId()->toRfc4122(), $matches);
        self::assertSame([$exact->getId()->toRfc4122(), $similar->getId()->toRfc4122()], $ids);
        self::assertSame([$exact], $repository->findDuplicatesByPerceptualHash($hash, 0));
        self::assertSame([], $repository->findDuplicatesByPerceptualHash(str_repeat('g', 64), 8));
    }

    public function testReferenceExcludesItselfFutureOutsideRadiusAndOldEvidence(): void
    {
        static::createClient();
        $hash = str_repeat('a', 64);
        $reference = $this->report($hash, '-1 hour');
        $nearby = $this->report('b'.substr($hash, 1), '-2 hours', 42.881, -8.54);
        $this->report($hash, '-2 hours', 42.90, -8.54);
        $this->report($hash, '-74 hours');
        $this->report($hash, '-30 minutes');
        $repository = static::entityManager()->getRepository(CitizenReport::class);

        self::assertSame([$nearby], $repository->findDuplicatesByPerceptualHash($hash, 8, $reference, 1000));
    }
}
