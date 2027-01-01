<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Durable, private, idempotent post-publication local evidence checks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE post_publication_checks (
                report_id UUID NOT NULL REFERENCES citizen_reports(id) ON DELETE CASCADE,
                published_at TIMESTAMPTZ NOT NULL,
                due_at TIMESTAMPTZ NOT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'scheduled',
                checked_at TIMESTAMPTZ,
                nearby_published_count INTEGER,
                stored_firms_matches INTEGER,
                CONSTRAINT post_publication_checks_pk PRIMARY KEY (report_id,published_at),
                CONSTRAINT post_publication_checks_status CHECK (status IN ('scheduled','completed','obsolete')),
                CONSTRAINT post_publication_checks_counts CHECK (
                    (nearby_published_count IS NULL OR nearby_published_count >= 0)
                    AND (stored_firms_matches IS NULL OR stored_firms_matches BETWEEN 0 AND 100)
                ),
                CONSTRAINT post_publication_checks_lifecycle CHECK (
                    (status = 'scheduled' AND checked_at IS NULL AND nearby_published_count IS NULL AND stored_firms_matches IS NULL)
                    OR (status = 'completed' AND checked_at IS NOT NULL AND nearby_published_count IS NOT NULL AND stored_firms_matches IS NOT NULL)
                    OR (status = 'obsolete' AND checked_at IS NOT NULL AND nearby_published_count IS NULL AND stored_firms_matches IS NULL)
                ),
                CONSTRAINT post_publication_checks_due CHECK (due_at = published_at + INTERVAL '72 hours')
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE post_publication_checks');
    }
}
