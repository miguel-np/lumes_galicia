<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persistent idempotent FIRMS detections and complete latest snapshots';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE fire_detections (
            detection_id VARCHAR(64) PRIMARY KEY,
            source VARCHAR(64) NOT NULL,
            satellite VARCHAR(32) NOT NULL,
            observed_at TIMESTAMPTZ NOT NULL,
            latitude DOUBLE PRECISION NOT NULL CHECK (latitude BETWEEN -90 AND 90),
            longitude DOUBLE PRECISION NOT NULL CHECK (longitude BETWEEN -180 AND 180),
            frp DOUBLE PRECISION NOT NULL CHECK (frp >= 0 AND frp < 'Infinity'::double precision),
            confidence VARCHAR(1) NOT NULL CHECK (confidence IN ('l', 'n', 'h')),
            position geography(Point,4326) NOT NULL,
            first_seen_at TIMESTAMPTZ NOT NULL,
            last_seen_at TIMESTAMPTZ NOT NULL,
            CHECK (last_seen_at >= first_seen_at)
        )");
        $this->addSql('CREATE INDEX idx_fire_detections_position ON fire_detections USING GIST (position)');
        $this->addSql('CREATE INDEX idx_fire_detections_source_time ON fire_detections (source, observed_at DESC)');
        $this->addSql("CREATE TABLE firms_source_snapshots (
            scope_id VARCHAR(64) PRIMARY KEY,
            source VARCHAR(64) NOT NULL,
            area_bbox VARCHAR(64) NOT NULL,
            days_back SMALLINT NOT NULL CHECK (days_back BETWEEN 1 AND 5),
            last_attempt_at TIMESTAMPTZ DEFAULT NULL,
            attempt_status VARCHAR(16) NOT NULL CHECK (attempt_status IN ('available', 'empty', 'stale', 'unavailable')),
            fetched_at TIMESTAMPTZ DEFAULT NULL,
            latest_detection_at TIMESTAMPTZ DEFAULT NULL,
            detections JSONB DEFAULT NULL,
            CHECK ((fetched_at IS NULL AND detections IS NULL AND latest_detection_at IS NULL) OR
                   (fetched_at IS NOT NULL AND detections IS NOT NULL AND jsonb_typeof(detections) = 'array'))
        )");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE firms_source_snapshots');
        $this->addSql('DROP TABLE fire_detections');
    }
}
