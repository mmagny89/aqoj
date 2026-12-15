<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F05/F01 : verbes d\'action, attributs solo/campagne et familles grand public sur game (anciennes colonnes conservées jusqu\'à F06)';
    }

    public function up(Schema $schema): void
    {
        // Défauts conservés : un NOT NULL sans défaut ferait échouer, plus loin, un test sans rapport.
        // Les valeurs se posent ensuite par `app:recompute-taxonomy` (rejouable), pas ici : les règles vivent en PHP.
        $this->addSql("ALTER TABLE game ADD COLUMN IF NOT EXISTS action_verbs JSON NOT NULL DEFAULT '[]'");
        $this->addSql('ALTER TABLE game ADD COLUMN IF NOT EXISTS is_solo BOOLEAN NOT NULL DEFAULT FALSE');
        $this->addSql('ALTER TABLE game ADD COLUMN IF NOT EXISTS is_campaign BOOLEAN NOT NULL DEFAULT FALSE');
        $this->addSql("ALTER TABLE game ADD COLUMN IF NOT EXISTS audience_families JSON NOT NULL DEFAULT '[]'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS audience_families');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS is_campaign');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS is_solo');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS action_verbs');
    }
}
