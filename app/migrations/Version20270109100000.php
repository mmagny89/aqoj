<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270109100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vidéos de règles : une vidéo peut servir plusieurs jeux (rule_video_extra_game et vue rule_video_link)';
    }

    public function up(Schema $schema): void
    {
        // `rule_video.game_id` reste le jeu principal (rapprochement automatique) ; les jeux ajoutés à la main sont ici.
        $this->addSql('CREATE TABLE IF NOT EXISTS rule_video_extra_game (
            video_id INT NOT NULL REFERENCES rule_video (id) ON DELETE CASCADE,
            game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
            PRIMARY KEY (video_id, game_id)
        )');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_rule_video_extra_game ON rule_video_extra_game (game_id)');
        // Tous les couples vidéo ↔ jeu : lecture unique pour l'affichage, l'arbitrage et la règle « une vidéo par jeu ».
        $this->addSql('CREATE OR REPLACE VIEW rule_video_link AS
            SELECT id AS video_id, game_id FROM rule_video WHERE game_id IS NOT NULL
            UNION
            SELECT video_id, game_id FROM rule_video_extra_game');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP VIEW IF EXISTS rule_video_link');
        $this->addSql('DROP TABLE IF EXISTS rule_video_extra_game');
    }
}
