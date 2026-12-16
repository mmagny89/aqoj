<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F16 : vidéos de règles LudoChrono (une ligne par vidéo YouTube, rattachée ou non à un jeu). */
final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée rule_video (youtube_id unique, statut de rapprochement contraint)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS rule_video (
                id SERIAL PRIMARY KEY,
                youtube_id VARCHAR(32) NOT NULL,
                title VARCHAR(255) NOT NULL,
                published_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                game_id INT DEFAULT NULL REFERENCES game (id) ON DELETE SET NULL,
                match_status VARCHAR(16) NOT NULL DEFAULT 'pending',
                available BOOLEAN NOT NULL DEFAULT TRUE,
                fetched_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                CONSTRAINT rule_video_youtube_id_unique UNIQUE (youtube_id),
                CONSTRAINT rule_video_match_status_check CHECK (match_status IN ('auto', 'pending', 'manual', 'detached'))
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_rule_video_game ON rule_video (game_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS rule_video');
    }
}
