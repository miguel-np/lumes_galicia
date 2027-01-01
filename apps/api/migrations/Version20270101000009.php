<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Minimal immutable Xunta RSS evidence metadata and retrievals, without unrelated news content';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE xunta_rural_feed_snapshots (
                contract_version VARCHAR(32) NOT NULL,
                sha256 VARCHAR(64) NOT NULL,
                source_url TEXT NOT NULL,
                coverage VARCHAR(32) NOT NULL,
                item_count SMALLINT NOT NULL,
                candidate_count SMALLINT NOT NULL,
                earliest_published_at TIMESTAMPTZ NOT NULL,
                latest_published_at TIMESTAMPTZ NOT NULL,
                candidates JSONB NOT NULL,
                PRIMARY KEY (contract_version, sha256),
                CONSTRAINT xunta_rss_contract_version CHECK (contract_version ~ '^xunta-rural-rss-v[1-9][0-9]*$'),
                CONSTRAINT xunta_rss_sha CHECK (sha256 ~ '^[a-f0-9]{64}$'),
                CONSTRAINT xunta_rss_source CHECK (source_url = 'https://www.xunta.gal/gl/novas_rss.htm?category=Taxonomias/Web/Novas/Departamentos/Medio_Rural/'),
                CONSTRAINT xunta_rss_coverage CHECK (coverage = 'limited_recent_news'),
                CONSTRAINT xunta_rss_dates CHECK (earliest_published_at <= latest_published_at),
                CONSTRAINT xunta_rss_counts CHECK (item_count BETWEEN 1 AND 100 AND candidate_count BETWEEN 0 AND item_count),
                CONSTRAINT xunta_rss_candidates CHECK (jsonb_typeof(candidates) = 'array' AND jsonb_array_length(candidates) = candidate_count)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE xunta_rural_feed_retrievals (
                contract_version VARCHAR(32) NOT NULL,
                sha256 VARCHAR(64) NOT NULL,
                retrieved_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (contract_version, sha256, retrieved_at),
                CONSTRAINT xunta_rss_retrieval_snapshot FOREIGN KEY (contract_version, sha256)
                    REFERENCES xunta_rural_feed_snapshots (contract_version, sha256)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_xunta_feed_retrieved_at ON xunta_rural_feed_retrievals (retrieved_at DESC)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE xunta_rural_feed_retrievals');
        $this->addSql('DROP TABLE xunta_rural_feed_snapshots');
    }
}
