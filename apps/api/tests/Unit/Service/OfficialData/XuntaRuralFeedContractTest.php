<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\XuntaRuralFeedContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XuntaRuralFeedContractTest extends TestCase
{
    private const URL = 'https://www.xunta.gal/gl/notas-de-prensa/-/nova/012345/aviso-ficticio';

    public function testSelectsOperationalCandidatesWithoutClaimingIncidentCoverage(): void
    {
        $raw = self::feed(self::item('Extinguido un incendio forestal no concello ficticio').self::item('Medidas de prevención de incendios forestais', str_replace('012345', '012346', self::URL)));
        $result = (new XuntaRuralFeedContract())->decode($raw, self::now());

        self::assertSame(2, $result['item_count']);
        self::assertSame(hash('sha256', $raw), $result['sha256']);
        self::assertSame('2026-12-30T14:31:32+00:00', $result['latest_published_at']);
        self::assertSame([['notice_id' => '012345', 'source_url' => self::URL, 'published_at' => '2026-12-30T14:31:32+00:00']], $result['candidates']);
        self::assertArrayNotHasKey('active_fires', $result);
        self::assertStringNotContainsString('prevención', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testNoCandidateNeverMeansNoFires(): void
    {
        $result = (new XuntaRuralFeedContract())->decode(self::feed(self::item('Prevención de incendios forestais')), self::now());
        self::assertSame([], $result['candidates']);
        self::assertSame(1, $result['item_count']);
    }

    #[DataProvider('invalidDocuments')]
    public function testRejectsUntrustedOrAmbiguousFeed(string $raw): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new XuntaRuralFeedContract())->decode($raw, self::now());
    }

    /** @return iterable<string,array{string}> */
    public static function invalidDocuments(): iterable
    {
        $valid = self::feed(self::item('Extinguido un incendio forestal'));
        yield 'malformed' => ['<rss>'];
        yield 'doctype' => ['<!DOCTYPE rss [<!ENTITY x "x">]>'.$valid];
        yield 'wrong department' => [str_replace('C. do Medio Rural', 'C. de Sanidade', $valid)];
        yield 'foreign URL' => [str_replace('www.xunta.gal/gl/notas-de-prensa', 'example.com/gl/notas-de-prensa', $valid)];
        yield 'tracking query' => [str_replace('aviso-ficticio', 'aviso-ficticio?foo=bar', $valid)];
        yield 'guid mismatch' => [str_replace('<guid>'.self::URL, '<guid>'.str_replace('012345', '012346', self::URL), $valid)];
        yield 'invalid date' => [str_replace('Wed, 30 Dec 2026', 'Thu, 30 Dec 2026', $valid)];
        yield 'future date' => [str_replace('Wed, 30 Dec 2026', 'Mon, 04 Jan 2027', $valid)];
        yield 'conflicting id' => [self::feed(self::item('Extinguido incendio forestal').self::item('Controlado incendio forestal'))];
        yield 'empty feed' => [self::feed('')];
        yield 'too large' => [str_repeat('x', 2097153)];
        yield 'contradicting XML encoding' => ['<?xml version="1.0" encoding="ISO-8859-1"?>'.$valid];
        yield 'invalid utf8' => [str_replace('incendio', "\xff", $valid)];
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2027-01-01T19:00:00Z');
    }

    private static function item(string $title, string $url = self::URL): string
    {
        return '<item><title>'.$title.'</title><link>'.$url.'</link><guid>'.$url.'</guid><description>Texto ficticio.</description><pubDate>Wed, 30 Dec 2026 15:31:32 +0100</pubDate></item>';
    }

    private static function feed(string $items): string
    {
        return '<rss version="2.0"><channel><title>RSS do Portal da Xunta de Galicia</title><link>https://www.xunta.gal/</link><description>Novas da Xunta - C. do Medio Rural</description><language>gl</language>'.$items.'</channel></rss>';
    }
}
