<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F12 : marque « adhésion expirée » posée par la revérification nocturne';
    }

    public function up(Schema $schema): void
    {
        // Défaut explicite : aucun compte existant n'est bloqué par la migration.
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS membership_expired BOOLEAN NOT NULL DEFAULT FALSE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS membership_expired');
    }
}
