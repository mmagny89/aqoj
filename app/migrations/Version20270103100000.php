<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270103100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index GIN sur game.implements_bgg_ids : retrouver les rééditions des jeux possédés sans balayer tout le catalogue (260 ms → 10 ms)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_game_implements_gin ON game USING gin (implements_bgg_ids)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_game_implements_gin');
    }
}
