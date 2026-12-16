<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F23 : un membre écarte une recommandation signée de son accueil. */
final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée recommendation_dismissal (cascade recommandation et membre, un écartement par couple)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS recommendation_dismissal (
                recommendation_id INT NOT NULL REFERENCES association_recommendation (id) ON DELETE CASCADE,
                user_id INT NOT NULL REFERENCES app_user (id) ON DELETE CASCADE,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
                CONSTRAINT uniq_reco_dismissal UNIQUE (recommendation_id, user_id)
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_reco_dismissal_user ON recommendation_dismissal (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS recommendation_dismissal');
    }
}
