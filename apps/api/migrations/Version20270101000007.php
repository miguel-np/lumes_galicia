<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record successful IGE retrievals independently of immutable document content';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE ige_historical_retrievals (
                table_id SMALLINT NOT NULL,
                observed_year SMALLINT NOT NULL,
                retrieved_at TIMESTAMPTZ NOT NULL,
                sha256 VARCHAR(64) NOT NULL,
                PRIMARY KEY (table_id, observed_year, retrieved_at, sha256),
                FOREIGN KEY (table_id, observed_year, sha256) REFERENCES ige_historical_snapshots (table_id, observed_year, sha256) ON DELETE CASCADE
            )
            SQL);
        $this->addSql('INSERT INTO ige_historical_retrievals (table_id, observed_year, retrieved_at, sha256) SELECT table_id, observed_year, retrieved_at, sha256 FROM ige_historical_snapshots');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ige_historical_retrievals');
    }
}
