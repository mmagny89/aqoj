<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270104100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'game.alt_names : noms alternatifs BGG (alphabet latin, plafonnés), cherchés avec le nom affiché et le nom d\'origine';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE game ADD COLUMN IF NOT EXISTS alt_names JSONB NOT NULL DEFAULT '[]'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP COLUMN IF EXISTS alt_names');
    }
}
