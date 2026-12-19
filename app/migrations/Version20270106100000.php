<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270106100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "invitation_code.grants_animator : un code d'invitation peut faire du compte créé un animateur";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invitation_code ADD COLUMN IF NOT EXISTS grants_animator BOOLEAN NOT NULL DEFAULT FALSE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invitation_code DROP COLUMN IF EXISTS grants_animator');
    }
}
