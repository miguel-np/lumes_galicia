<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20250614190000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS postgis');

        $this->addSql('CREATE TABLE users (
            id UUID NOT NULL,
            email VARCHAR(180) NOT NULL,
            roles JSONB NOT NULL,
            password VARCHAR(255) NOT NULL,
            reputation_score DOUBLE PRECISION NOT NULL DEFAULT 1.0,
            total_reports INT NOT NULL DEFAULT 0,
            validated_reports INT NOT NULL DEFAULT 0,
            rejected_reports INT NOT NULL DEFAULT 0,
            created_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_users_email ON users (email)');

        $this->addSql('CREATE TABLE audit_identities (
            id UUID NOT NULL,
            user_id UUID NOT NULL,
            session_hash VARCHAR(128) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL,
            expires_at TIMESTAMPTZ NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_ai_user_id ON audit_identities (user_id)');
        $this->addSql('CREATE INDEX idx_ai_session ON audit_identities (session_hash)');
        $this->addSql('CREATE INDEX idx_ai_expires ON audit_identities (expires_at)');
        $this->addSql('ALTER TABLE audit_identities ADD CONSTRAINT fk_ai_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE audit_events (
            id UUID NOT NULL,
            session_hash VARCHAR(128) NOT NULL,
            event_type VARCHAR(100) NOT NULL,
            event_data JSONB NOT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMPTZ NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_ae_session ON audit_events (session_hash)');
        $this->addSql('CREATE INDEX idx_ae_type ON audit_events (event_type)');
        $this->addSql('CREATE INDEX idx_ae_created ON audit_events (created_at)');

        $this->addSql('CREATE TABLE citizen_reports (
            id UUID NOT NULL,
            reporter_phone_hash VARCHAR(128) NOT NULL,
            photo_url VARCHAR(2048) DEFAULT NULL,
            photo_s3_key VARCHAR(1024) DEFAULT NULL,
            reported_latitude DOUBLE PRECISION NOT NULL,
            reported_longitude DOUBLE PRECISION NOT NULL,
            exif_latitude DOUBLE PRECISION DEFAULT NULL,
            exif_longitude DOUBLE PRECISION DEFAULT NULL,
            exif_timestamp TIMESTAMPTZ DEFAULT NULL,
            device_info JSONB DEFAULT NULL,
            report_description TEXT DEFAULT NULL,
            severity_level VARCHAR(20) NOT NULL,
            validation_status VARCHAR(20) NOT NULL,
            moderation_notes TEXT DEFAULT NULL,
            ai_labels JSONB DEFAULT NULL,
            perceptual_hash VARCHAR(128) DEFAULT NULL,
            is_duplicate_of_id UUID DEFAULT NULL,
            created_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL,
            published_at TIMESTAMPTZ DEFAULT NULL,
            published_photo_url VARCHAR(2048) DEFAULT NULL,
            moderator_id UUID DEFAULT NULL,
            technical_score DOUBLE PRECISION DEFAULT NULL,
            ai_score DOUBLE PRECISION DEFAULT NULL,
            identity_score DOUBLE PRECISION DEFAULT NULL,
            reputation_score DOUBLE PRECISION DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_citizen_reports_status ON citizen_reports (validation_status)');
        $this->addSql('CREATE INDEX idx_citizen_reports_created ON citizen_reports (created_at)');
        $this->addSql('CREATE INDEX idx_citizen_reports_hash ON citizen_reports (perceptual_hash)');
        $this->addSql('CREATE INDEX idx_citizen_reports_moderator ON citizen_reports (moderator_id)');
        $this->addSql('ALTER TABLE citizen_reports ADD CONSTRAINT fk_cr_duplicate FOREIGN KEY (is_duplicate_of_id) REFERENCES citizen_reports(id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE citizen_reports ADD CONSTRAINT fk_cr_moderator FOREIGN KEY (moderator_id) REFERENCES users(id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE moderation_queues (
            id UUID NOT NULL,
            report_id UUID NOT NULL,
            assigned_to_id UUID DEFAULT NULL,
            status VARCHAR(20) NOT NULL,
            priority INT NOT NULL DEFAULT 0,
            created_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL,
            reviewed_at TIMESTAMPTZ DEFAULT NULL,
            review_notes TEXT DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_mq_report_id ON moderation_queues (report_id)');
        $this->addSql('CREATE INDEX idx_mq_status ON moderation_queues (status)');
        $this->addSql('CREATE INDEX idx_mq_priority ON moderation_queues (priority)');
        $this->addSql('CREATE INDEX idx_mq_assigned ON moderation_queues (assigned_to_id)');
        $this->addSql('ALTER TABLE moderation_queues ADD CONSTRAINT fk_mq_report FOREIGN KEY (report_id) REFERENCES citizen_reports(id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE moderation_queues ADD CONSTRAINT fk_mq_assigned_to FOREIGN KEY (assigned_to_id) REFERENCES users(id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE user_reputations (
            id UUID NOT NULL,
            user_id UUID NOT NULL,
            score DOUBLE PRECISION NOT NULL DEFAULT 1.0,
            total_weight DOUBLE PRECISION NOT NULL DEFAULT 0.0,
            report_count INT NOT NULL DEFAULT 0,
            last_updated TIMESTAMPTZ NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('ALTER TABLE user_reputations ADD CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('CREATE TABLE municipality_risks (
            id UUID NOT NULL,
            municipality_code VARCHAR(10) NOT NULL,
            municipality_name VARCHAR(150) NOT NULL,
            irdi_score DOUBLE PRECISION NOT NULL DEFAULT 0.0,
            fire_history_score DOUBLE PRECISION NOT NULL DEFAULT 0.0,
            vegetation_score DOUBLE PRECISION NOT NULL DEFAULT 0.0,
            climate_score DOUBLE PRECISION NOT NULL DEFAULT 0.0,
            last_updated TIMESTAMPTZ NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_mr_code ON municipality_risks (municipality_code)');

        $this->addSql('CREATE TABLE refresh_tokens (
            id SERIAL NOT NULL,
            refresh_token VARCHAR(128) NOT NULL,
            username VARCHAR(255) NOT NULL,
            valid TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_rt_token ON refresh_tokens (refresh_token)');

        $this->addSql('CREATE TABLE messenger_messages (
            id BIGSERIAL NOT NULL,
            body TEXT NOT NULL,
            headers TEXT NOT NULL,
            queue_name VARCHAR(190) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL,
            available_at TIMESTAMPTZ NOT NULL,
            delivered_at TIMESTAMPTZ DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_mm_queue ON messenger_messages (queue_name)');
        $this->addSql('CREATE INDEX idx_mm_available ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX idx_mm_delivered ON messenger_messages (delivered_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS messenger_messages');
        $this->addSql('DROP TABLE IF EXISTS refresh_tokens');
        $this->addSql('DROP TABLE IF EXISTS municipality_risks');
        $this->addSql('DROP TABLE IF EXISTS user_reputations');
        $this->addSql('DROP TABLE IF EXISTS moderation_queues');
        $this->addSql('DROP TABLE IF EXISTS citizen_reports');
        $this->addSql('DROP TABLE IF EXISTS audit_events');
        $this->addSql('DROP TABLE IF EXISTS audit_identities');
        $this->addSql('DROP TABLE IF EXISTS users');
    }
}
