<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Validates only the documented IGE ordered-array payload for nonnegative historical statistics.
 * Does not establish source identity, completeness, date/territory meaning or permission to publish.
 * Callers must supply the independently verified table's exact metadata and key columns.
 */
final class IgeHistoricalTableValidator
{
    private const MAX_COLUMNS = 64;
    private const MAX_ROWS = 50_000;
    private const MAX_CELL_BYTES = 1024;
    private const MISSING_MARKERS = ['*', '..', '-'];

    /**
     * @param array<string,mixed> $payload
     * @param list<string>        $expectedColumns
     * @param list<int>           $keyColumnIndexes
     * @param list<int>           $paddedKeyIndexes
     *
     * @return array{variables:list<string>,datos:list<list<int|string>>}
     */
    public function validate(array $payload, array $expectedColumns, array $keyColumnIndexes, array $paddedKeyIndexes = []): array
    {
        $this->assertConfiguration($expectedColumns, $keyColumnIndexes);
        if ([] !== array_diff($paddedKeyIndexes, $keyColumnIndexes)) {
            throw new \InvalidArgumentException('Invalid IGE padded key index.');
        }
        if (2 !== \count($payload) || ($payload['variables'] ?? null) !== $expectedColumns || !isset($payload['datos']) || !\is_array($payload['datos']) || !array_is_list($payload['datos']) || \count($payload['datos']) > self::MAX_ROWS) {
            throw new \UnexpectedValueException('Unexpected IGE payload structure or table metadata.');
        }

        $rows = [];
        $seen = [];
        foreach ($payload['datos'] as $rawRow) {
            $row = $this->validateRow($rawRow, \count($expectedColumns));
            $key = [];
            foreach ($keyColumnIndexes as $index) {
                $keyCell = (string) $row[$index];
                if (\in_array($index, $paddedKeyIndexes, true)) {
                    $keyCell = rtrim($keyCell, ' ');
                }
                if ('' === $keyCell || trim($keyCell) !== $keyCell) {
                    throw new \UnexpectedValueException('Missing or ambiguous IGE classification key.');
                }
                $key[] = $keyCell;
            }
            // IGE's documented rows may represent the same code as integer or string.
            // Preserve each cell exactly; compare string representation for identity only.
            $identity = json_encode($key, JSON_THROW_ON_ERROR);
            if (isset($seen[$identity])) {
                throw new \UnexpectedValueException('Duplicate IGE observation key.');
            }
            $seen[$identity] = true;
            $rows[] = $row;
        }

        return ['variables' => $expectedColumns, 'datos' => $rows];
    }

    /**
     * @param list<string> $columns
     * @param list<int>    $keyIndexes
     */
    private function assertConfiguration(array $columns, array $keyIndexes): void
    {
        if (\count($columns) < 3 || \count($columns) > self::MAX_COLUMNS || ['DatoN', 'DatoT'] !== \array_slice($columns, -2) || \count($columns) !== \count(array_unique($columns)) || [] === $keyIndexes || \count($keyIndexes) !== \count(array_unique($keyIndexes))) {
            throw new \InvalidArgumentException('Invalid IGE table contract.');
        }
        foreach ($columns as $column) {
            if ('' === trim($column) || !self::validText($column)) {
                throw new \InvalidArgumentException('Invalid IGE column metadata.');
            }
        }
        foreach ($keyIndexes as $index) {
            if ($index < 0 || $index >= \count($columns) - 2) {
                throw new \InvalidArgumentException('Invalid IGE classification key index.');
            }
        }
    }

    /** @return list<int|string> */
    private function validateRow(mixed $rawRow, int $width): array
    {
        if (!\is_array($rawRow) || !array_is_list($rawRow) || \count($rawRow) !== $width) {
            throw new \UnexpectedValueException('Malformed IGE row.');
        }
        $row = [];
        foreach ($rawRow as $cell) {
            if (!\is_int($cell) && (!\is_string($cell) || !self::validText($cell))) {
                throw new \UnexpectedValueException('Unsupported IGE cell type or encoding.');
            }
            $row[] = $cell;
        }
        $numeric = $row[$width - 2];
        $display = $row[$width - 1];
        if (!\is_string($display)) {
            throw new \UnexpectedValueException('IGE DatoT must be textual.');
        }
        $markedMissing = \in_array($display, self::MISSING_MARKERS, true);
        if ('' === $numeric) {
            if (!$markedMissing) {
                throw new \UnexpectedValueException('IGE missing value has no recognized explanation.');
            }
        } elseif ($markedMissing || 1 !== preg_match('/\A(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)\z/', (string) $numeric)) {
            throw new \UnexpectedValueException('Unsupported IGE numerical observation.');
        }

        return $row;
    }

    private static function validText(string $value): bool
    {
        return \strlen($value) <= self::MAX_CELL_BYTES && 1 === preg_match('//u', $value) && 0 === preg_match('/[\x00-\x1F\x7F]/u', $value);
    }
}
