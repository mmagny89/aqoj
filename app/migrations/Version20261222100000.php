<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F18 : « Qui peut m'expliquer ? », les membres volontaires pour expliquer un jeu (opt-in par jeu, nom saisi). */
final class Version20261222100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée explainer (clé unique user_id + game_id, suppression en cascade avec le compte et le jeu)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS explainer (
                user_id INT NOT NULL REFERENCES app_user (id) ON DELETE CASCADE,
                game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
                display_name VARCHAR(30) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
                CONSTRAINT explainer_pkey PRIMARY KEY (user_id, game_id)
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_explainer_game ON explainer (game_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS explainer');
    }
}
