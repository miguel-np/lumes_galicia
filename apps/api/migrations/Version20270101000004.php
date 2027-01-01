<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store separately reviewed public descriptions; leave historical descriptions private.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE citizen_reports ADD public_description VARCHAR(1000) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE citizen_reports DROP public_description');
    }
}
