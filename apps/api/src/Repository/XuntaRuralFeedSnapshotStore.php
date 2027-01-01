<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\XuntaRuralFeedContract;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Append-only local sandbox records of partial RSS discovery. Raw bytes are
 * validated and hashed in memory, but neither unrelated news nor HTML is stored.
 */
final readonly class XuntaRuralFeedSnapshotStore
{
    public const CONTRACT_VERSION = 'xunta-rural-rss-v1';

    public function __construct(
        private Connection $connection,
        private XuntaRuralFeedContract $contract,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function assertLocalSandbox(): void
    {
        $params = $this->connection->getParams();
        $database = $params['dbname'] ?? null;
        if (!\in_array($this->environment, ['dev', 'test'], true)
            || !\in_array($params['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            || !\is_string($database) || !(str_ends_with($database, '_test') || str_ends_with($database, '_xunta_sandbox'))) {
            throw new \LogicException('Xunta RSS storage requires a dedicated local sandbox database.');
        }
        if ($database !== $this->connection->fetchOne('SELECT current_database()')) {
            throw new \LogicException('Xunta sandbox database identity mismatch.');
        }
    }

    public function record(string $raw, \DateTimeImmutable $retrievedAt): bool
    {
        $this->assertLocalSandbox();
        $retrievedAt = $retrievedAt->setTimezone(new \DateTimeZone('UTC'));
        $data = $this->contract->decode($raw, $retrievedAt);
        $params = [
            'version' => self::CONTRACT_VERSION,
            'sha' => $data['sha256'],
            'url' => XuntaRuralFeedContract::SOURCE_URL,
            'coverage' => $data['coverage'],
            'items' => $data['item_count'],
            'count' => \count($data['candidates']),
            'earliest' => $data['earliest_published_at'],
            'latest' => $data['latest_published_at'],
            'candidates' => json_encode($data['candidates'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ];

        return $this->connection->transactional(function () use ($params, $retrievedAt): bool {
            $inserted = 1 === $this->connection->executeStatement(<<<'SQL'
                INSERT INTO xunta_rural_feed_snapshots (contract_version, sha256, source_url, coverage, item_count, candidate_count, earliest_published_at, latest_published_at, candidates)
                VALUES (:version, :sha, :url, :coverage, :items, :count, :earliest, :latest, CAST(:candidates AS jsonb))
                ON CONFLICT (contract_version, sha256) DO NOTHING
                SQL, $params);
            if (!$inserted) {
                // Refuse to associate a retrieval with mismatching stored
                // metadata; do not overwrite a previous evidence record.
                $consistent = $this->connection->fetchOne(<<<'SQL'
                    SELECT COUNT(*) FROM xunta_rural_feed_snapshots
                    WHERE contract_version = :version AND sha256 = :sha AND source_url = :url AND coverage = :coverage
                          AND item_count = :items AND candidate_count = :count
                          AND earliest_published_at = CAST(:earliest AS timestamptz) AND latest_published_at = CAST(:latest AS timestamptz)
                          AND candidates = CAST(:candidates AS jsonb)
                    SQL, $params);
                if (1 !== (int) $consistent) {
                    throw new \UnexpectedValueException('Stored Xunta evidence metadata conflicts.');
                }
            }
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO xunta_rural_feed_retrievals (contract_version, sha256, retrieved_at)
                VALUES (?, ?, ?) ON CONFLICT DO NOTHING
                SQL, [self::CONTRACT_VERSION, $params['sha'], $retrievedAt->format(\DATE_ATOM)]);

            return $inserted;
        });
    }
}
