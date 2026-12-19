<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270107100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "myludo_link : rapprochements MyLudo → catalogue mémorisés par joueur, pour ne pas les refaire à chaque import";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS myludo_link (
            user_id INT NOT NULL REFERENCES app_user (id) ON DELETE CASCADE,
            myludo_id VARCHAR(40) NOT NULL,
            game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW(),
            PRIMARY KEY (user_id, myludo_id)
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS myludo_link');
    }
}
