<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000003 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        // Expression index mirrors the guarded geography lookup. Retain the
        // existing created_at B-tree for the 72-hour candidate window.
        $this->addSql(<<<'SQL'
            CREATE INDEX idx_report_duplicate_geog ON citizen_reports USING GIST
            ((CASE WHEN reported_latitude BETWEEN -90 AND 90 AND reported_longitude BETWEEN -180 AND 180 THEN
                ST_SetSRID(ST_MakePoint(reported_longitude, reported_latitude), 4326)::geography
                ELSE NULL END))
            WHERE perceptual_hash IS NOT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_report_duplicate_geog');
    }
}
