<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\OfficialData;

use App\Service\OfficialData\IgeHistoricalTableValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IgeHistoricalTableValidatorTest extends TestCase
{
    private const COLUMNS = ['CodTempo', 'Tempo', 'CodEspazo', 'Espazo', 'DatoN', 'DatoT'];
    private const KEYS = [0, 2];

    public function testPreservesOrderedValuesWithoutEquatingZeroAndMissing(): void
    {
        $payload = self::payload([
            [2025, '2025', '0099', 'Distrito ficticio', '0', '0'],
            ['2024', '2024', '0099', 'Distrito ficticio', '', '*'],
            ['2023', '2023', '0099', 'Distrito ficticio', '', '..'],
            ['2022', '2022', '0099', 'Distrito ficticio', '', '-'],
            ['2021', '2021', '0099', 'Distrito ficticio', '1234.5600', '1.234,5600'],
            ['2019', '2019', '0099', 'Distrito ficticio', '.42', ',42'],
            ['2020', '2020', '0099', 'Distrito ficticio', 17, '17 (ficticio)'],
        ]);
        self::assertSame($payload, (new IgeHistoricalTableValidator())->validate($payload, self::COLUMNS, self::KEYS));
    }

    public function testPreservesProviderPaddedLabelsWithExplicitKeyConfiguration(): void
    {
        $payload = self::payload([['2025', '2025', 'Distrito ficticio  ', 'Ficticio', '1', '1']]);
        self::assertSame($payload, (new IgeHistoricalTableValidator())->validate($payload, self::COLUMNS, self::KEYS, [2]));
    }

    public function testRejectsDuplicatePaddedKeyWithoutChangingProviderValues(): void
    {
        $payload = self::payload([['2025', '2025', 'Distrito ficticio  ', 'Ficticio', '1', '1'], ['2025', '2025', 'Distrito ficticio', 'Ficticio', '2', '2']]);
        $this->expectException(\UnexpectedValueException::class);
        (new IgeHistoricalTableValidator())->validate($payload, self::COLUMNS, self::KEYS, [2]);
    }

    public function testEmptyTableIsNotConvertedToAStatistic(): void
    {
        $payload = self::payload([]);
        self::assertSame($payload, (new IgeHistoricalTableValidator())->validate($payload, self::COLUMNS, self::KEYS));
    }

    /** @return iterable<string, array{array<string,mixed>}> */
    public static function invalidPayloads(): iterable
    {
        $row = ['2025', '2025', '0099', 'Distrito ficticio', '1', '1'];
        yield 'missing data field' => [['variables' => self::COLUMNS]];
        yield 'unexpected envelope key' => [self::payload([$row]) + ['extra' => 'unknown']];
        yield 'unexpected column order' => [['variables' => ['Tempo', 'CodTempo', 'CodEspazo', 'Espazo', 'DatoN', 'DatoT'], 'datos' => [$row]]];
        yield 'object instead of row' => [self::payload([array_combine(self::COLUMNS, $row)])];
        yield 'short row' => [self::payload([array_slice($row, 0, 5)])];
        yield 'duplicate key despite JSON type or label differences' => [self::payload([$row, [2025, 'Año ficticio', '0099', 'Otro texto', '2', '2']])];
        yield 'missing classification' => [self::payload([['', '2025', '0099', 'Ficticio', '1', '1']])];
        yield 'ambiguous whitespace in key' => [self::payload([['2025', '2025', '0099 ', 'Ficticio', '1', '1']])];
        yield 'inconsistent missing value' => [self::payload([['2025', '2025', '0099', 'Ficticio', '', '0']])];
        yield 'missing symbol with actual number' => [self::payload([['2025', '2025', '0099', 'Ficticio', '0', '*']])];
        yield 'boolean numeric' => [self::payload([['2025', '2025', '0099', 'Ficticio', true, '1']])];
        yield 'float numeric not exact textual representation' => [self::payload([['2025', '2025', '0099', 'Ficticio', 1.25, '1,25']])];
        yield 'negative fire statistic' => [self::payload([['2025', '2025', '0099', 'Ficticio', '-1', '-1']])];
        yield 'localized numeric field' => [self::payload([['2025', '2025', '0099', 'Ficticio', '1,2', '1,2']])];
        yield 'nested cell' => [self::payload([['2025', '2025', '0099', ['Ficticio'], '1', '1']])];
        yield 'oversized cell' => [self::payload([['2025', '2025', '0099', str_repeat('x', 1025), '1', '1']])];
        yield 'control character' => [self::payload([['2025', '2025', '0099', "A\0B", '1', '1']])];
        yield 'invalid UTF-8' => [self::payload([['2025', '2025', '0099', "\xFF", '1', '1']])];
        yield 'oversized rows' => [self::payload(array_fill(0, 50001, $row))];
    }

    /** @param array<string,mixed> $payload */
    #[DataProvider('invalidPayloads')]
    public function testRejectsAmbiguousOrUnsupportedShape(array $payload): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new IgeHistoricalTableValidator())->validate($payload, self::COLUMNS, self::KEYS);
    }

    /** @return iterable<string, array{list<string>,list<int>}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'missing key' => [self::COLUMNS, []];
        yield 'value as key' => [self::COLUMNS, [4]];
        yield 'repeat key' => [self::COLUMNS, [0, 0]];
        yield 'invalid column order' => [['DatoN', 'DatoT', 'CodTempo'], [0]];
        yield 'duplicate column' => [['CodTempo', 'CodTempo', 'DatoN', 'DatoT'], [0]];
        yield 'negative key' => [self::COLUMNS, [-1]];
    }

    /**
     * @param list<string> $columns
     * @param list<int>    $keys
     */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidCallerConfiguration(array $columns, array $keys): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new IgeHistoricalTableValidator())->validate(self::payload([]), $columns, $keys);
    }

    /**
     * @param list<array<mixed>> $rows
     *
     * @return array{variables:list<string>,datos:list<array<mixed>>}
     */
    private static function payload(array $rows): array
    {
        return ['variables' => self::COLUMNS, 'datos' => $rows];
    }
}
