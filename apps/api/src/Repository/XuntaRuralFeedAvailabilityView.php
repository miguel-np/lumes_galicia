<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\XuntaRuralFeedContract;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * Read-only local evidence status. Retrieval recency is independent of
 * publication recency, and neither establishes current fire coverage.
 *
 * @phpstan-type Status 'not_imported'|'available_partial'|'stale'|'retrieval_conflict'|'unavailable'
 * @phpstan-type Availability array{status:Status,coverage:'limited_recent_news',current_incident_status:'not_established',source_url:string,retrieved_at:?string,sha256:?string,item_count:?int,candidate_count:?int,earliest_published_at:?string,latest_published_at:?string,retrieval_age_seconds:?int,latest_publication_age_seconds:?int}
 */
final readonly class XuntaRuralFeedAvailabilityView
{
    // Local retrieval freshness policy, not a guarantee of upstream updates.
    public const MAX_RETRIEVAL_AGE_SECONDS = 86400;

    public function __construct(private Connection $connection)
    {
    }

    /** @return Availability */
    public function view(\DateTimeImmutable $now): array
    {
        try {
            $rows = $this->connection->fetchAllAssociative(<<<'SQL'
                WITH latest AS (
                    SELECT MAX(retrieved_at) AS retrieved_at
                    FROM xunta_rural_feed_retrievals
                    WHERE contract_version = :version
                )
                SELECT s.sha256, s.source_url, s.coverage, s.item_count, s.candidate_count,
                       s.earliest_published_at, s.latest_published_at, s.candidates, r.retrieved_at
                FROM xunta_rural_feed_retrievals r
                JOIN latest l ON r.retrieved_at = l.retrieved_at
                JOIN xunta_rural_feed_snapshots s USING (contract_version, sha256)
                WHERE r.contract_version = :version
                LIMIT 2
                SQL, ['version' => XuntaRuralFeedSnapshotStore::CONTRACT_VERSION]);
            if ([] === $rows) {
                return $this->emptyView('not_imported');
            }
            $retrieved = $this->date($rows[0]['retrieved_at']);
            if ($retrieved > $now) {
                throw new \UnexpectedValueException('Future Xunta retrieval.');
            }
            if (1 !== \count($rows)) {
                $conflict = $this->emptyView('retrieval_conflict');
                $conflict['retrieved_at'] = $retrieved->format(\DATE_ATOM);

                return $conflict;
            }

            return $this->hydrate($rows[0], $retrieved, $now);
        } catch (Exception|\UnexpectedValueException|\InvalidArgumentException|\DateMalformedStringException|\JsonException) {
            return $this->emptyView('unavailable');
        }
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return Availability
     */
    private function hydrate(array $row, \DateTimeImmutable $retrieved, \DateTimeImmutable $now): array
    {
        $items = $this->count($row['item_count']);
        $candidates = $this->count($row['candidate_count']);
        $earliest = $this->date($row['earliest_published_at']);
        $latest = $this->date($row['latest_published_at']);
        $sha = $row['sha256'];
        if (!\is_string($sha) || 1 !== preg_match('/\A[a-f0-9]{64}\z/D', $sha)
            || XuntaRuralFeedContract::SOURCE_URL !== $row['source_url'] || 'limited_recent_news' !== $row['coverage']
            || $items < 1 || $items > 100 || $candidates > $items
            || $earliest > $latest || $latest > $retrieved || !\is_string($row['candidates'])) {
            throw new \UnexpectedValueException('Invalid stored Xunta feed metadata.');
        }
        $this->validateCandidates($row['candidates'], $candidates, $earliest, $latest);
        $age = $now->getTimestamp() - $retrieved->getTimestamp();
        $view = $this->emptyView($age >= self::MAX_RETRIEVAL_AGE_SECONDS ? 'stale' : 'available_partial');
        $view['retrieved_at'] = $retrieved->format(\DATE_ATOM);
        $view['sha256'] = $sha;
        $view['item_count'] = $items;
        $view['candidate_count'] = $candidates;
        $view['earliest_published_at'] = $earliest->format(\DATE_ATOM);
        $view['latest_published_at'] = $latest->format(\DATE_ATOM);
        $view['retrieval_age_seconds'] = $age;
        $view['latest_publication_age_seconds'] = $now->getTimestamp() - $latest->getTimestamp();

        return $view;
    }

    private function validateCandidates(string $json, int $count, \DateTimeImmutable $earliest, \DateTimeImmutable $latest): void
    {
        $decoded = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        if (!\is_array($decoded) || !array_is_list($decoded) || $count !== \count($decoded)) {
            throw new \UnexpectedValueException('Invalid stored Xunta candidate list.');
        }
        $seen = [];
        foreach ($decoded as $candidate) {
            if (!\is_array($candidate) || 3 !== \count($candidate)
                || !\is_string($candidate['notice_id'] ?? null) || !\is_string($candidate['source_url'] ?? null)
                || !\is_string($candidate['published_at'] ?? null)
                || $candidate['notice_id'] !== XuntaRuralFeedContract::noticeId($candidate['source_url'])
                || isset($seen[$candidate['notice_id']])) {
                throw new \UnexpectedValueException('Invalid stored Xunta candidate.');
            }
            $published = $this->date($candidate['published_at']);
            if ($candidate['published_at'] !== $published->format(\DATE_ATOM) || $published < $earliest || $published > $latest) {
                throw new \UnexpectedValueException('Stored Xunta candidate date outside bulletin.');
            }
            $seen[$candidate['notice_id']] = true;
        }
    }

    private function date(mixed $value): \DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            throw new \UnexpectedValueException('Missing stored Xunta date.');
        }

        return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
    }

    private function count(mixed $value): int
    {
        if (!\is_int($value) && (!\is_string($value) || 1 !== preg_match('/\A[0-9]{1,3}\z/D', $value))) {
            throw new \UnexpectedValueException('Invalid stored Xunta count.');
        }
        $count = (int) $value;
        if ($count < 0 || $count > 100) {
            throw new \UnexpectedValueException('Stored Xunta count outside bounds.');
        }

        return $count;
    }

    /**
     * @param Status $status
     *
     * @return Availability
     */
    private function emptyView(string $status): array
    {
        return [
            'status' => $status,
            'coverage' => 'limited_recent_news',
            'current_incident_status' => 'not_established',
            'source_url' => XuntaRuralFeedContract::SOURCE_URL,
            'retrieved_at' => null,
            'sha256' => null,
            'item_count' => null,
            'candidate_count' => null,
            'earliest_published_at' => null,
            'latest_published_at' => null,
            'retrieval_age_seconds' => null,
            'latest_publication_age_seconds' => null,
        ];
    }
}
