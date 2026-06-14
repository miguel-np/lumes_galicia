<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20250614190001 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE municipality_risks ADD COLUMN geometry geography(Polygon,4326) DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_municipality_risks_geometry ON municipality_risks USING GIST (geometry)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE municipality_risks DROP COLUMN IF EXISTS geometry');
    }
}
