<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F15 : mot de l'asso sur un jeu (280 caractères au plus, garanti aussi par la base). */
final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute game.association_note (texte nul, CHECK 280 caractères)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game ADD COLUMN IF NOT EXISTS association_note TEXT DEFAULT NULL');
        $this->addSql("DO \$\$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'game_association_note_len') THEN ALTER TABLE game ADD CONSTRAINT game_association_note_len CHECK (association_note IS NULL OR char_length(association_note) <= 280); END IF; END \$\$");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP CONSTRAINT IF EXISTS game_association_note_len');
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS association_note');
    }
}
