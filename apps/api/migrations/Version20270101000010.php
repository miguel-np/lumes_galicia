<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000010 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Archived Xunta document evidence and retrievals, distinct from incident identity';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE xunta_archived_evidence (
                contract_version VARCHAR(32) NOT NULL,
                notice_id VARCHAR(6) NOT NULL,
                semantic_sha256 VARCHAR(64) NOT NULL,
                source_url TEXT NOT NULL,
                published_date DATE NOT NULL,
                evidence_type VARCHAR(40) NOT NULL,
                payload JSONB NOT NULL,
                PRIMARY KEY (contract_version, notice_id, semantic_sha256),
                CONSTRAINT xunta_archive_contract CHECK (contract_version ~ '^xunta-archive-v[1-9][0-9]*$'),
                CONSTRAINT xunta_archive_identity CHECK (notice_id ~ '^[0-9]{6}$' AND semantic_sha256 ~ '^[a-f0-9]{64}$'),
                CONSTRAINT xunta_archive_source CHECK (source_url ~ '^https://www\.xunta\.gal/gl/notas-de-prensa/-/nova/[0-9]{6}/[a-z0-9-]+$' AND split_part(source_url, '/', 8) = notice_id),
                CONSTRAINT xunta_archive_type CHECK (evidence_type IN ('historical_official_notice','historical_multi_notice_review')),
                CONSTRAINT xunta_archive_payload CHECK (COALESCE((
                    jsonb_typeof(payload) = 'object'
                    AND jsonb_exists_all(payload, ARRAY['notice_id','source_url','published_date','evidence_type','incident_identity_status','current_incident_status'])
                    AND payload->>'notice_id' = notice_id
                    AND payload->>'source_url' = source_url
                    AND payload->>'published_date' = published_date::text
                    AND payload->>'evidence_type' = evidence_type
                    AND payload->>'incident_identity_status' = 'unresolved'
                    AND payload->>'current_incident_status' = 'not_established'
                    AND NOT jsonb_exists_any(payload, ARRAY['raw','raw_document','sha256','retrieved_at','incident_id','current_status'])
                ), false))
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE xunta_archived_retrievals (
                contract_version VARCHAR(32) NOT NULL,
                notice_id VARCHAR(6) NOT NULL,
                semantic_sha256 VARCHAR(64) NOT NULL,
                raw_sha256 VARCHAR(64) NOT NULL,
                retrieved_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (contract_version, notice_id, raw_sha256, retrieved_at),
                CONSTRAINT xunta_archive_raw_sha CHECK (raw_sha256 ~ '^[a-f0-9]{64}$'),
                CONSTRAINT xunta_archive_retrieval_evidence FOREIGN KEY (contract_version, notice_id, semantic_sha256)
                    REFERENCES xunta_archived_evidence (contract_version, notice_id, semantic_sha256)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_xunta_archive_retrieval_evidence ON xunta_archived_retrievals (contract_version, notice_id, semantic_sha256, retrieved_at DESC)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE xunta_archived_retrievals');
        $this->addSql('DROP TABLE xunta_archived_evidence');
    }
}
