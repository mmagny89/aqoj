<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F29 : note d'un jeu saisie par le membre (de 1 à 10, par demi-point), même sans posséder le jeu, et vue de la
 * note effective (saisie, sinon importée). `user_game.bgg_user_rating` n'est pas touchée.
 */
final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table game_rating (note saisie) et vue user_game_rating_effective (note saisie, sinon importée)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS game_rating (
                user_id    INTEGER      NOT NULL,
                game_id    INTEGER      NOT NULL,
                rating     NUMERIC(3,1) NOT NULL,
                created_at TIMESTAMP(0) NOT NULL DEFAULT NOW(),
                updated_at TIMESTAMP(0) NOT NULL DEFAULT NOW(),
                PRIMARY KEY (user_id, game_id),
                CONSTRAINT fk_game_rating_user FOREIGN KEY (user_id) REFERENCES app_user(id) ON DELETE CASCADE,
                CONSTRAINT fk_game_rating_game FOREIGN KEY (game_id) REFERENCES game(id) ON DELETE CASCADE,
                CONSTRAINT chk_game_rating_value CHECK (rating BETWEEN 1 AND 10 AND rating * 2 = floor(rating * 2))
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_game_rating_game ON game_rating (game_id)');

        // Seule définition de la règle : les lecteurs prennent cette vue, aucun ne la refait.
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE VIEW user_game_rating_effective AS
                SELECT user_id, game_id, rating::numeric AS rating FROM game_rating
                UNION ALL
                SELECT ug.user_id, ug.game_id, ug.bgg_user_rating::numeric AS rating
                FROM user_game ug
                WHERE ug.bgg_user_rating IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM game_rating gr WHERE gr.user_id = ug.user_id AND gr.game_id = ug.game_id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP VIEW IF EXISTS user_game_rating_effective');
        $this->addSql('DROP TABLE IF EXISTS game_rating');
    }
}
