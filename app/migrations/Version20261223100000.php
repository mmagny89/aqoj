<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F19 : jeux repères, la douzaine de jeux connus qui sert de questionnaire de goûts (liste choisie par les animateurs). */
final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée reference_game (jeu en clé primaire, position unique ≥ 1, suppression en cascade avec le jeu)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS reference_game (
                game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
                position INT NOT NULL,
                CONSTRAINT reference_game_pkey PRIMARY KEY (game_id),
                CONSTRAINT reference_game_position_key UNIQUE (position),
                CONSTRAINT reference_game_position_min CHECK (position >= 1)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS reference_game');
    }
}
