<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F22 : recommandation signée d'un animateur à un membre (ou à tous), valable 60 jours. */
final class Version20261224100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée association_recommendation (cascade jeu, auteur, destinataire ; unicité par jeu et destinataire ; mot ≤ 280)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS association_recommendation (
                id SERIAL PRIMARY KEY,
                game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
                author_id INT NOT NULL REFERENCES app_user (id) ON DELETE CASCADE,
                recipient_id INT NULL REFERENCES app_user (id) ON DELETE CASCADE,
                author_name VARCHAR(30) NOT NULL,
                note TEXT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
                expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                CONSTRAINT association_recommendation_note_max CHECK (note IS NULL OR char_length(note) <= 280)
            )
            SQL);
        // Un envoi identique met à jour la ligne : un destinataire donné d'un côté, « tous » de l'autre.
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_assoc_reco_recipient ON association_recommendation (game_id, recipient_id) WHERE recipient_id IS NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_assoc_reco_all ON association_recommendation (game_id) WHERE recipient_id IS NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_assoc_reco_author ON association_recommendation (author_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_assoc_reco_recipient ON association_recommendation (recipient_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_assoc_reco_expires ON association_recommendation (expires_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS association_recommendation');
    }
}
