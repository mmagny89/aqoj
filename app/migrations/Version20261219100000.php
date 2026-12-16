<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** F13 : drapeau animateur (écrit le mot de l'asso sans accéder à l'administration). */
final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute app_user.is_animator (booléen, faux par défaut)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS is_animator BOOLEAN NOT NULL DEFAULT FALSE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS is_animator');
    }
}
