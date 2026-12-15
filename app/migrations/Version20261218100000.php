<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retire le numéro d'adhérent déclaré (non vérifié) : seul `membership_number`, vérifié auprès d'edj, subsiste. */
final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Retire app_user.member_number (numéro d'adhérent déclaré, non vérifié)";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS member_number');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS member_number VARCHAR(16) DEFAULT NULL');
    }
}
