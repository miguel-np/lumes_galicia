<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000002 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE municipal_boundaries (code VARCHAR(5) PRIMARY KEY, name VARCHAR(150) NOT NULL, province VARCHAR(50) NOT NULL, source_version VARCHAR(100) NOT NULL, boundary geometry(MultiPolygon,4326) NOT NULL, CONSTRAINT municipal_boundary_valid CHECK (ST_IsValid(boundary) AND NOT ST_IsEmpty(boundary)))');
        $this->addSql('CREATE INDEX idx_municipal_boundaries_geom ON municipal_boundaries USING GIST (boundary)');
        $this->addSql('ALTER TABLE citizen_reports ADD resolved_municipality VARCHAR(150) DEFAULT NULL, ADD resolved_province VARCHAR(50) DEFAULT NULL, ADD geocoding_source_version VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE citizen_reports DROP resolved_municipality, DROP resolved_province, DROP geocoding_source_version');
        $this->addSql('DROP TABLE municipal_boundaries');
    }
}
