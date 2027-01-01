<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\IgeHistoricalYearContract;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Local-only append-only storage. Each distinct source version retains its original bytes. */
final readonly class IgeHistoricalSnapshotStore
{
    public function __construct(
        private Connection $connection,
        private IgeHistoricalYearContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function assertLocalSandbox(): void
    {
        $params = $this->connection->getParams();
        $database = $params['dbname'] ?? null;
        if (!\in_array($this->environment, ['dev', 'test'], true) || !\in_array($params['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true) || !\is_string($database) || !(str_ends_with($database, '_test') || str_ends_with($database, '_ige_sandbox'))) {
            throw new \LogicException('IGE storage requires a dedicated local sandbox database.');
        }
        if ($database !== $this->connection->fetchOne('SELECT current_database()')) {
            throw new \LogicException('IGE sandbox database identity mismatch.');
        }
    }

    public function record(int $table, int $year, \DateTimeImmutable $retrievedAt, string $raw): bool
    {
        $this->assertLocalSandbox();
        $retrievedAt = $retrievedAt->setTimezone(new \DateTimeZone('UTC'));
        $url = IgeHistoricalYearContract::sourceUrl($table, $year, $retrievedAt);
        $data = $this->contract->decode($raw, $table, $year);
        $payload = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $sha = hash('sha256', $raw);
        $timestamp = $retrievedAt->format(\DATE_ATOM);

        return $this->connection->transactional(function () use ($table, $year, $sha, $url, $timestamp, $data, $raw, $payload): bool {
            $inserted = 1 === $this->connection->executeStatement(<<<'SQL'
                INSERT INTO ige_historical_snapshots (table_id, observed_year, sha256, source_url, retrieved_at, row_count, raw_document, payload)
                VALUES (?, ?, ?, ?, ?, ?, decode(?, 'base64'), CAST(? AS jsonb))
                ON CONFLICT (table_id, observed_year, sha256) DO NOTHING
                SQL, [$table, $year, $sha, $url, $timestamp, \count($data['datos']), base64_encode($raw), $payload]);
            $this->connection->executeStatement('INSERT INTO ige_historical_retrievals (table_id, observed_year, retrieved_at, sha256) VALUES (?, ?, ?, ?) ON CONFLICT DO NOTHING', [$table, $year, $timestamp, $sha]);

            return $inserted;
        });
    }
}
