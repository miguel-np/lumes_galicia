<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\OfficialData\XuntaArchivedMultiNoticeContract;
use App\Service\OfficialData\XuntaArchivedNoticeContract;
use App\Service\OfficialData\XuntaEvidenceFingerprint;
use App\Service\OfficialData\XuntaLocalSandboxGuard;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Append-only, local sandbox storage of archived document evidence.
 * A normalized document revision is not an incident identity.
 *
 * @phpstan-import-type ArchivedNotice from XuntaArchivedNoticeContract
 * @phpstan-import-type MultiResult from XuntaArchivedMultiNoticeContract
 *
 * @phpstan-type Recorded array{inserted:bool,notice_id:string,source_url:string,semantic_sha256:string,raw_sha256:string,retrieved_at:string,evidence_type:'historical_official_notice'|'historical_multi_notice_review',incident_identity_status:'unresolved',current_incident_status:'not_established'}
 */
final readonly class XuntaArchivedEvidenceStore
{
    public const CONTRACT_VERSION = 'xunta-archive-v1';

    public function __construct(
        private Connection $connection,
        private XuntaArchivedNoticeContract $single,
        private XuntaArchivedMultiNoticeContract $multi,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function assertLocalSandbox(): void
    {
        (new XuntaLocalSandboxGuard($this->connection, $this->environment))->assertLocalSandbox();
    }

    /** @return Recorded */
    public function recordSingle(string $raw, string $url, \DateTimeImmutable $retrievedAt): array
    {
        $this->assertLocalSandbox();

        return $this->record($this->single->decode($raw, $url, $retrievedAt));
    }

    /** @return Recorded */
    public function recordMulti(string $raw, string $url, \DateTimeImmutable $retrievedAt): array
    {
        $this->assertLocalSandbox();

        return $this->record($this->multi->decode($raw, $url, $retrievedAt));
    }

    /**
     * @param ArchivedNotice|MultiResult $result
     *
     * @return Recorded
     */
    private function record(array $result): array
    {
        $rawSha = $result['sha256'];
        $retrievedAt = $result['retrieved_at'];
        // Dynamic HTML and retrieval time are not semantic changes to the
        // official fields. Keep them separately as document provenance.
        $payload = $result;
        unset($payload['sha256'], $payload['retrieved_at']);
        $payload['incident_identity_status'] = 'unresolved';
        $payload['current_incident_status'] = 'not_established';
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $semanticSha = XuntaEvidenceFingerprint::hash($payload);
        $params = [
            'version' => self::CONTRACT_VERSION,
            'notice' => $result['notice_id'],
            'semantic' => $semanticSha,
            'url' => $result['source_url'],
            'published' => $result['published_date'],
            'type' => $result['evidence_type'],
            'payload' => $json,
        ];

        return $this->connection->transactional(function () use ($params, $result, $rawSha, $retrievedAt, $semanticSha): array {
            $inserted = 1 === $this->connection->executeStatement(<<<'SQL'
                INSERT INTO xunta_archived_evidence (contract_version, notice_id, semantic_sha256, source_url, published_date, evidence_type, payload)
                VALUES (:version, :notice, :semantic, :url, :published, :type, CAST(:payload AS jsonb))
                ON CONFLICT (contract_version, notice_id, semantic_sha256) DO NOTHING
                SQL, $params);
            if (!$inserted) {
                $consistent = $this->connection->fetchOne(<<<'SQL'
                    SELECT COUNT(*) FROM xunta_archived_evidence
                    WHERE contract_version = :version AND notice_id = :notice AND semantic_sha256 = :semantic
                          AND source_url = :url AND published_date = CAST(:published AS date)
                          AND evidence_type = :type AND payload = CAST(:payload AS jsonb)
                    SQL, $params);
                if (1 !== (int) $consistent) {
                    throw new \UnexpectedValueException('Stored Xunta archived evidence conflicts.');
                }
            }
            $retrieval = [
                'version' => self::CONTRACT_VERSION,
                'notice' => $result['notice_id'],
                'semantic' => $semanticSha,
                'raw' => $rawSha,
                'retrieved' => $retrievedAt,
            ];
            $stored = $this->connection->executeStatement(<<<'SQL'
                INSERT INTO xunta_archived_retrievals (contract_version, notice_id, semantic_sha256, raw_sha256, retrieved_at)
                VALUES (:version, :notice, :semantic, :raw, :retrieved) ON CONFLICT DO NOTHING
                SQL, $retrieval);
            if (0 === $stored) {
                $consistent = $this->connection->fetchOne(<<<'SQL'
                    SELECT COUNT(*) FROM xunta_archived_retrievals
                    WHERE contract_version = :version AND notice_id = :notice AND semantic_sha256 = :semantic
                          AND raw_sha256 = :raw AND retrieved_at = CAST(:retrieved AS timestamptz)
                    SQL, $retrieval);
                if (1 !== (int) $consistent) {
                    throw new \UnexpectedValueException('Conflicting archived Xunta retrieval.');
                }
            }

            return [
                'inserted' => $inserted,
                'notice_id' => $result['notice_id'],
                'source_url' => $result['source_url'],
                'semantic_sha256' => $semanticSha,
                'raw_sha256' => $rawSha,
                'retrieved_at' => $retrievedAt,
                'evidence_type' => $result['evidence_type'],
                'incident_identity_status' => 'unresolved',
                'current_incident_status' => 'not_established',
            ];
        });
    }
}
