<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F25 : codes-barres des boîtes, liens validés et propositions à modérer. */
final class Version20261226100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée game_barcode (un code, un jeu) et barcode_proposal (unique par code et jeu, auteur effaçable)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS game_barcode (
                code VARCHAR(13) NOT NULL PRIMARY KEY,
                game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
                source VARCHAR(16) NOT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
                CONSTRAINT chk_game_barcode_source CHECK (source IN ('association', 'myludo', 'admin'))
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_game_barcode_game ON game_barcode (game_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS barcode_proposal (
                id SERIAL PRIMARY KEY,
                code VARCHAR(13) NOT NULL,
                game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
                user_id INT DEFAULT NULL REFERENCES app_user (id) ON DELETE SET NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
                CONSTRAINT uniq_barcode_proposal UNIQUE (code, game_id)
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_barcode_proposal_game ON barcode_proposal (game_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_barcode_proposal_user ON barcode_proposal (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS barcode_proposal');
        $this->addSql('DROP TABLE IF EXISTS game_barcode');
    }
}
