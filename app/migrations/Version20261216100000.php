<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "F11 : adhésion vérifiée auprès d'edj (numéro unique, fin de saison, dispense) et dispense portée par un code d'invitation";
    }

    public function up(Schema $schema): void
    {
        // Colonnes nulles ou à défaut explicite : aucun compte existant n'est modifié. Le numéro DÉCLARÉ
        // (member_number, non vérifié) reste à part : seul membership_number prouve une adhésion.
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS membership_number VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS membership_valid_until DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS membership_exempt BOOLEAN NOT NULL DEFAULT FALSE');
        // Un numéro = un compte (plusieurs NULL restent permis).
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_app_user_membership_number ON app_user (membership_number)');
        $this->addSql('ALTER TABLE invitation_code ADD COLUMN IF NOT EXISTS dispense_adhesion BOOLEAN NOT NULL DEFAULT FALSE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invitation_code DROP COLUMN IF EXISTS dispense_adhesion');
        $this->addSql('DROP INDEX IF EXISTS uniq_app_user_membership_number');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS membership_exempt');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS membership_valid_until');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS membership_number');
    }
}
