<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F07 : origine des jeux possédés (user_game.origin : bgg, myludo ou manual)';
    }

    public function up(Schema $schema): void
    {
        // Les lignes existantes prennent le défaut 'bgg' : aucun NULL.
        $this->addSql("ALTER TABLE user_game ADD COLUMN IF NOT EXISTS origin VARCHAR(10) NOT NULL DEFAULT 'bgg'");
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_user_game_origin') THEN
                    ALTER TABLE user_game ADD CONSTRAINT chk_user_game_origin CHECK (origin IN ('bgg', 'myludo', 'manual'));
                END IF;
            END
            $$
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_game DROP CONSTRAINT IF EXISTS chk_user_game_origin');
        $this->addSql('ALTER TABLE user_game DROP COLUMN IF EXISTS origin');
    }
}
