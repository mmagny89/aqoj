<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270103110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index user_game(game_id) : « qui possède ce jeu » (ludothèque commune, souhaits, volontaires) sans balayer la table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_user_game_game ON user_game (game_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_user_game_game');
    }
}
