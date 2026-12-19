<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notes BGG du joueur sur des jeux qu\'il ne possède pas (table bgg_rating, vue user_game_rating_effective)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS bgg_rating (
            user_id INT NOT NULL REFERENCES app_user (id) ON DELETE CASCADE,
            game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
            rating NUMERIC(3,1) NOT NULL CHECK (rating BETWEEN 1 AND 10),
            PRIMARY KEY (user_id, game_id)
        )');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_bgg_rating_game ON bgg_rating (game_id)');

        // Priorité : note saisie, puis note importée de la ludothèque (BGG ou MyLudo), puis note BGG d'un jeu non possédé.
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE VIEW user_game_rating_effective AS
                SELECT user_id, game_id, rating::numeric AS rating FROM game_rating
                UNION ALL
                SELECT ug.user_id, ug.game_id, ug.bgg_user_rating::numeric AS rating
                FROM user_game ug
                WHERE ug.bgg_user_rating IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM game_rating gr WHERE gr.user_id = ug.user_id AND gr.game_id = ug.game_id)
                UNION ALL
                SELECT br.user_id, br.game_id, br.rating::numeric AS rating
                FROM bgg_rating br
                WHERE NOT EXISTS (SELECT 1 FROM game_rating gr WHERE gr.user_id = br.user_id AND gr.game_id = br.game_id)
                  AND NOT EXISTS (SELECT 1 FROM user_game ug WHERE ug.user_id = br.user_id AND ug.game_id = br.game_id AND ug.bgg_user_rating IS NOT NULL)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE VIEW user_game_rating_effective AS
                SELECT user_id, game_id, rating::numeric AS rating FROM game_rating
                UNION ALL
                SELECT ug.user_id, ug.game_id, ug.bgg_user_rating::numeric AS rating
                FROM user_game ug
                WHERE ug.bgg_user_rating IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM game_rating gr WHERE gr.user_id = ug.user_id AND gr.game_id = ug.game_id)
            SQL);
        $this->addSql('DROP TABLE IF EXISTS bgg_rating');
    }
}
