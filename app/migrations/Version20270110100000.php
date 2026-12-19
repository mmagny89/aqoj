<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270110100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'myludo_link_association : rapprochements MyLudo → catalogue de la ludothèque de l\'association, partagés entre administrateurs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS myludo_link_association (
            myludo_id VARCHAR(40) NOT NULL PRIMARY KEY,
            game_id INT NOT NULL REFERENCES game (id) ON DELETE CASCADE,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS myludo_link_association');
    }
}
