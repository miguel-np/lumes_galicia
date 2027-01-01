<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Immutable original IGE annual source documents and validated observations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE ige_historical_snapshots (
                table_id SMALLINT NOT NULL,
                observed_year SMALLINT NOT NULL,
                sha256 VARCHAR(64) NOT NULL,
                source_url TEXT NOT NULL,
                retrieved_at TIMESTAMPTZ NOT NULL,
                row_count INTEGER NOT NULL,
                raw_document BYTEA NOT NULL,
                payload JSONB NOT NULL,
                PRIMARY KEY (table_id, observed_year, sha256),
                CONSTRAINT ige_historical_scope CHECK (
                    ((table_id = 238 AND observed_year BETWEEN 2001 AND 2006 AND row_count = 1125)
                    OR (table_id = 3726 AND observed_year >= 2007 AND row_count = 96))
                    AND observed_year < EXTRACT(YEAR FROM retrieved_at AT TIME ZONE 'UTC')
                ),
                CONSTRAINT ige_historical_url CHECK (source_url = 'https://www.ige.gal/igebdt/igeapi/json/datos/' || table_id || '/1:' || observed_year),
                CONSTRAINT ige_historical_raw CHECK (octet_length(raw_document) BETWEEN 1 AND 2097152 AND sha256 = encode(sha256(raw_document), 'hex')),
                CONSTRAINT ige_historical_payload CHECK (jsonb_typeof(payload) = 'object' AND jsonb_exists(payload, 'variables') AND jsonb_exists(payload, 'datos') AND jsonb_typeof(payload->'variables') = 'array' AND jsonb_typeof(payload->'datos') = 'array' AND jsonb_array_length(payload->'datos') = row_count)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ige_historical_snapshots');
    }
}
