<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F06 : retrait des colonnes game mechanic_families, detected_engines, primary_engine ; goûts déclarés remis à zéro';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS mechanic_families');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS detected_engines');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS primary_engine');

        // Décision du 2026-12-15 : les anciennes clés (Engelstein) ne se traduisent pas, le joueur redéclare ses goûts.
        // Le défaut '[]' de la colonne est conservé. Les préférences calculées se refont par `app:recompute-preferences`.
        $this->addSql("UPDATE user_preference SET declared_families = '[]', ranked_families = '[]', top_engines = '[]', top_support = '[]'");
    }

    public function down(Schema $schema): void
    {
        // Colonnes remises avec leurs défauts d'origine ; leurs valeurs ne reviennent pas (les goûts remis à zéro non plus).
        $this->addSql("ALTER TABLE game ADD COLUMN IF NOT EXISTS mechanic_families JSON NOT NULL DEFAULT '[]'");
        $this->addSql("ALTER TABLE game ADD COLUMN IF NOT EXISTS detected_engines JSON NOT NULL DEFAULT '[]'");
        $this->addSql('ALTER TABLE game ADD COLUMN IF NOT EXISTS primary_engine VARCHAR(50) DEFAULT NULL');
    }
}
