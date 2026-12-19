<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F32 : partage des envies de jeu (une ligne = consentement, nom affiché saisi)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS wish_sharing (
            user_id INT NOT NULL PRIMARY KEY REFERENCES app_user (id) ON DELETE CASCADE,
            display_name VARCHAR(30) NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS wish_sharing');
    }
}
