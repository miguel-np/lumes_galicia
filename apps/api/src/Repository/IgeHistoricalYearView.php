<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\IgeHistoricalYearContract;
use App\Service\OfficialData\IgeHistoricalYearReader;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Reads only previously validated official source documents; no HTTP client or writes.
 *
 * @phpstan-type HistoryView array{status:string,provider:string,metric:string,table:int,year:int,source_url:string,retrieved_at:?string,sha256:?string,row_count:?int,attribution:string,data:?array{variables:list<string>,datos:list<list<int|string>>}}
 */
final readonly class IgeHistoricalYearView
{
    public function __construct(private Connection $connection, private IgeHistoricalYearContract $contract, private ?LoggerInterface $logger = null)
    {
    }

    /** @return HistoryView */
    public function view(int $year, \DateTimeImmutable $now): array
    {
        foreach ($this->range($year, $year, $now) as $view) {
            return $view;
        }

        return $this->emptyView($year, $now, 'not_imported');
    }

    /** @return iterable<HistoryView> */
    public function range(int $from, int $to, \DateTimeImmutable $now): iterable
    {
        if ($from < 2001 || $to < $from || $to - $from >= 30 || $to >= (int) $now->format('Y')) {
            throw new \InvalidArgumentException('Unsupported IGE year range.');
        }
        $observations = $this->connection->iterateAssociative(<<<'SQL'
            WITH latest AS (
                SELECT table_id, observed_year, MAX(retrieved_at) AS retrieved_at
                FROM ige_historical_retrievals
                WHERE observed_year BETWEEN ? AND ?
                GROUP BY table_id, observed_year
            ), ranked AS (
                SELECT r.table_id, r.observed_year, r.retrieved_at, r.sha256,
                    COUNT(*) OVER (PARTITION BY r.table_id, r.observed_year) AS revisions,
                    ROW_NUMBER() OVER (PARTITION BY r.table_id, r.observed_year ORDER BY r.sha256) AS position
                FROM ige_historical_retrievals r
                JOIN latest l USING (table_id, observed_year, retrieved_at)
            )
            SELECT r.table_id, r.observed_year, r.retrieved_at, r.revisions, s.source_url, s.sha256, s.row_count,
                CASE WHEN r.revisions = 1 THEN encode(s.raw_document, 'base64') ELSE NULL END AS raw
            FROM ranked r
            JOIN ige_historical_snapshots s USING (table_id, observed_year, sha256)
            WHERE r.position = 1 ORDER BY r.observed_year
            SQL, [$from, $to]);
        $year = $from;
        foreach ($observations as $row) {
            $observedYear = (int) $row['observed_year'];
            if ($observedYear < $year || $observedYear > $to) {
                throw new \UnexpectedValueException('Unexpected stored IGE time selection.');
            }
            while ($year < $observedYear) {
                yield $this->emptyView($year++, $now, 'not_imported');
            }

            try {
                yield $this->hydrate($year, $now, $row);
            } catch (\UnexpectedValueException|\InvalidArgumentException|\DateMalformedStringException) {
                $this->logger?->warning('IGE historical document could not be validated');
                yield $this->emptyView($year, $now, 'unavailable');
            }
            ++$year;
        }
        while ($year <= $to) {
            yield $this->emptyView($year++, $now, 'not_imported');
        }
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return HistoryView
     */
    private function hydrate(int $year, \DateTimeImmutable $now, array $row): array
    {
        $view = $this->emptyView($year, $now, 'not_imported');
        $table = $view['table'];
        if ((int) $row['table_id'] !== $table || !\is_string($row['retrieved_at'])) {
            throw new \UnexpectedValueException('Invalid IGE retrieval metadata.');
        }
        $view['retrieved_at'] = (new \DateTimeImmutable($row['retrieved_at']))->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        if ((int) $row['revisions'] > 1) {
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
