<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\OfficialNoticeClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OfficialNoticeClockTest extends TestCase
{
    /** @return iterable<string, array{string,string,string,string}> */
    public static function validTimes(): iterable
    {
        yield 'summer offset' => ['2026-07-14', 'today', '17:00', '2026-07-14T15:00:00+00:00'];
        yield 'winter offset' => ['2027-01-03', 'today', '09:00', '2027-01-03T08:00:00+00:00'];
        yield 'previous calendar year' => ['2027-01-01', 'yesterday', '23:30', '2026-12-31T22:30:00+00:00'];
        yield 'local midnight maps to prior UTC day' => ['2026-07-14', 'today', '00:05', '2026-07-13T22:05:00+00:00'];
        yield 'before spring jump' => ['2026-03-29', 'today', '01:59', '2026-03-29T00:59:00+00:00'];
        yield 'after spring jump' => ['2026-03-29', 'today', '03:00', '2026-03-29T01:00:00+00:00'];
        yield 'before fall overlap' => ['2026-10-25', 'today', '01:30', '2026-10-24T23:30:00+00:00'];
        yield 'after fall overlap' => ['2026-10-25', 'today', '03:30', '2026-10-25T02:30:00+00:00'];
        yield 'previous calendar day uses its own offset' => ['2026-03-30', 'yesterday', '01:30', '2026-03-29T00:30:00+00:00'];
    }

    #[DataProvider('validTimes')]
    public function testResolvesAgainstDeclaredPublicationDateNotFetchTime(string $date, string $day, string $time, string $expected): void
    {
        self::assertSame(['instant' => $expected, 'precision' => 'minute'], (new OfficialNoticeClock())->resolve($date, $day, $time));
    }

    /** @return iterable<string, array{string,string,string}> */
    public static function invalidTimes(): iterable
    {
        yield 'nonexistent leap day' => ['2027-02-29', 'today', '12:00'];
        yield 'zero year' => ['0000-01-01', 'today', '12:00'];
        yield 'month missing zero' => ['2027-1-01', 'today', '12:00'];
        yield 'timestamp instead of date' => ['2027-01-01T10:00:00+01:00', 'today', '12:00'];
        yield 'unknown day token' => ['2027-01-01', 'tomorrow', '12:00'];
        yield 'empty date' => ['', 'today', '12:00'];
        yield 'invalid 24-hour time' => ['2027-01-01', 'today', '24:00'];
        yield 'invalid minutes' => ['2027-01-01', 'today', '12:60'];
        yield 'unverified time precision' => ['2027-01-01', 'today', '12:00:33'];
        yield 'spring gap' => ['2026-03-29', 'today', '02:30'];
        yield 'fall overlap' => ['2026-10-25', 'today', '02:30'];
        yield 'fall overlap the previous calendar day' => ['2026-10-26', 'yesterday', '02:30'];
        yield 'date before representable year' => ['0001-01-01', 'yesterday', '12:00'];
    }

    #[DataProvider('invalidTimes')]
    public function testRejectsAmbiguousOrUnknownTimestampInsteadOfInventingIt(string $date, string $day, string $time): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new OfficialNoticeClock())->resolve($date, $day, $time);
    }
}
