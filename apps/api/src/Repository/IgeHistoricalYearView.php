<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\IgeHistoricalYearContract;
use App\Service\OfficialData\IgeHistoricalYearReader;
use Doctrine\DBAL\Connection;

/**
 * Reads only previously validated official source documents; no HTTP client or writes.
 *
 * @phpstan-type HistoryView array{status:string,provider:string,metric:string,table:int,year:int,source_url:string,retrieved_at:?string,sha256:?string,row_count:?int,attribution:string,data:?array{variables:list<string>,datos:list<list<int|string>>}}
 */
final readonly class IgeHistoricalYearView
{
    public function __construct(private Connection $connection, private IgeHistoricalYearContract $contract)
    {
    }

    /** @return HistoryView */
    public function view(int $year, \DateTimeImmutable $now): array
    {
        $view = $this->emptyView($year, $now, 'not_imported');
        $table = $view['table'];
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT s.source_url, s.sha256, s.row_count, encode(s.raw_document, 'base64') AS raw, r.retrieved_at
            FROM ige_historical_retrievals r
            JOIN ige_historical_snapshots s USING (table_id, observed_year, sha256)
            WHERE r.table_id = ? AND r.observed_year = ? AND r.retrieved_at = (
                SELECT MAX(retrieved_at) FROM ige_historical_retrievals WHERE table_id = ? AND observed_year = ?
            )
            ORDER BY s.sha256 LIMIT 2
            SQL, [$table, $year, $table, $year]);
        if ([] === $rows) {
            return $view;
        }
        $row = $rows[0];
        if (!\is_string($row['retrieved_at'])) {
            throw new \UnexpectedValueException('Invalid IGE retrieval metadata.');
        }
        $view['retrieved_at'] = (new \DateTimeImmutable($row['retrieved_at']))->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        if (\count($rows) > 1) {
            $view['status'] = 'revision_conflict';

            return $view;
        }
        $raw = \is_string($row['raw']) ? base64_decode($row['raw'], true) : false;
        if (false === $raw || !\is_string($row['sha256']) || !hash_equals(hash('sha256', $raw), $row['sha256']) || $row['source_url'] !== $view['source_url']) {
            throw new \UnexpectedValueException('Invalid IGE original document.');
        }
        $data = $this->contract->decode($raw, $table, $year);
        if ((int) $row['row_count'] !== \count($data['datos'])) {
            throw new \UnexpectedValueException('Invalid IGE observation count.');
        }
        $view['status'] = 'available';
        $view['sha256'] = $row['sha256'];
        $view['row_count'] = \count($data['datos']);
        $view['data'] = $data;

        return $view;
    }

    /** @return HistoryView */
    public function emptyView(int $year, \DateTimeImmutable $now, string $status): array
    {
        $table = $year <= 2006 ? 238 : 3726;

        return ['status' => $status, 'provider' => 'IGE', 'metric' => 'historical_annual_statistics', 'table' => $table, 'year' => $year, 'source_url' => IgeHistoricalYearContract::sourceUrl($table, $year, $now), 'retrieved_at' => null, 'sha256' => null, 'row_count' => null, 'attribution' => IgeHistoricalYearReader::ATTRIBUTION, 'data' => null];
    }
}
