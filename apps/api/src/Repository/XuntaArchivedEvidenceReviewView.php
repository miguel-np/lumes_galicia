<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\XuntaEvidenceFingerprint;
use App\Service\OfficialData\XuntaRuralFeedContract;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * Read-only latest document revision for review, never a current incident list.
 *
 * @phpstan-type Status 'not_imported'|'available_for_review'|'revision_conflict'|'unavailable'
 * @phpstan-type ReviewView array{status:Status,notice_id:string,current_incident_status:'not_established',retrieved_at:?string,semantic_sha256:?string,raw_sha256:?list<string>,evidence:?array<string,mixed>}
 */
final readonly class XuntaArchivedEvidenceReviewView
{
    public function __construct(private Connection $connection)
    {
    }

    /** @return ReviewView */
    public function view(string $noticeId, \DateTimeImmutable $now): array
    {
        if (1 !== preg_match('/\A[0-9]{6}\z/D', $noticeId)) {
            throw new \InvalidArgumentException('Invalid Xunta notice ID.');
        }

        try {
            // Different HTML hashes with the same semantic revision and
            // retrieval timestamp are not a conflict. Group by semantics.
            $rows = $this->connection->fetchAllAssociative(<<<'SQL'
                WITH latest AS (
                    SELECT MAX(retrieved_at) AS retrieved_at
                    FROM xunta_archived_retrievals
                    WHERE contract_version = :version AND notice_id = :notice
                ), grouped AS (
                    SELECT r.contract_version, r.notice_id, r.semantic_sha256, r.retrieved_at,
                           json_agg(r.raw_sha256 ORDER BY r.raw_sha256) AS raw_hashes
                    FROM xunta_archived_retrievals r
                    JOIN latest l ON r.retrieved_at = l.retrieved_at
                    WHERE r.contract_version = :version AND r.notice_id = :notice
                    GROUP BY r.contract_version, r.notice_id, r.semantic_sha256, r.retrieved_at
                )
                SELECT g.semantic_sha256, g.retrieved_at, g.raw_hashes, e.source_url, e.published_date, e.evidence_type, e.payload
                FROM grouped g
                JOIN xunta_archived_evidence e USING (contract_version, notice_id, semantic_sha256)
                LIMIT 2
                SQL, ['version' => XuntaArchivedEvidenceStore::CONTRACT_VERSION, 'notice' => $noticeId]);
            if ([] === $rows) {
                return $this->emptyView($noticeId, 'not_imported');
            }
            if (!\is_string($rows[0]['retrieved_at'])) {
                throw new \UnexpectedValueException('Invalid Xunta archival retrieval.');
            }
            $retrieved = (new \DateTimeImmutable($rows[0]['retrieved_at']))->setTimezone(new \DateTimeZone('UTC'));
            if ($retrieved > $now) {
                throw new \UnexpectedValueException('Future Xunta archival retrieval.');
            }
            if (1 !== \count($rows)) {
                $view = $this->emptyView($noticeId, 'revision_conflict');
                $view['retrieved_at'] = $retrieved->format(\DATE_ATOM);

                return $view;
            }

            return $this->hydrate($noticeId, $retrieved, $rows[0]);
        } catch (Exception|\JsonException|\UnexpectedValueException|\InvalidArgumentException|\DateMalformedStringException) {
            return $this->emptyView($noticeId, 'unavailable');
        }
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return ReviewView
     */
    private function hydrate(string $noticeId, \DateTimeImmutable $retrieved, array $row): array
    {
        if (!\is_string($row['semantic_sha256']) || !\is_string($row['source_url']) || !\is_string($row['payload'])
            || !\is_string($row['raw_hashes']) || !\is_string($row['published_date'])
            || $noticeId !== XuntaRuralFeedContract::noticeId($row['source_url'])) {
            throw new \UnexpectedValueException('Invalid Xunta archive metadata.');
        }
        $payload = json_decode($row['payload'], true, 16, JSON_THROW_ON_ERROR);
        if (!\is_array($payload) || array_is_list($payload)
            || $noticeId !== ($payload['notice_id'] ?? null) || $row['source_url'] !== ($payload['source_url'] ?? null)
            || $row['published_date'] !== ($payload['published_date'] ?? null) || $row['evidence_type'] !== ($payload['evidence_type'] ?? null)
            || 'unresolved' !== ($payload['incident_identity_status'] ?? null) || 'not_established' !== ($payload['current_incident_status'] ?? null)
            || !hash_equals($row['semantic_sha256'], XuntaEvidenceFingerprint::hash($payload))) {
            throw new \UnexpectedValueException('Invalid Xunta archive normalized evidence.');
        }
        $hashes = json_decode($row['raw_hashes'], true, 4, JSON_THROW_ON_ERROR);
        if (!\is_array($hashes) || !array_is_list($hashes) || [] === $hashes || \count($hashes) > 100) {
            throw new \UnexpectedValueException('Invalid Xunta archive retrieval hashes.');
        }
        foreach ($hashes as $hash) {
            if (!\is_string($hash) || 1 !== preg_match('/\A[a-f0-9]{64}\z/D', $hash)) {
                throw new \UnexpectedValueException('Invalid Xunta archive retrieval hash.');
            }
        }
        if (\count(array_unique($hashes)) !== \count($hashes)) {
            throw new \UnexpectedValueException('Duplicate Xunta archive retrieval hashes.');
        }
        $view = $this->emptyView($noticeId, 'available_for_review');
        $view['retrieved_at'] = $retrieved->format(\DATE_ATOM);
        $view['semantic_sha256'] = $row['semantic_sha256'];
        $view['raw_sha256'] = $hashes;
        $view['evidence'] = $payload;

        return $view;
    }

    /**
     * @param Status $status
     *
     * @return ReviewView
     */
    private function emptyView(string $noticeId, string $status): array
    {
        return [
            'status' => $status,
            'notice_id' => $noticeId,
            'current_incident_status' => 'not_established',
            'retrieved_at' => null,
            'semantic_sha256' => null,
            'raw_sha256' => null,
            'evidence' => null,
        ];
    }
}
