<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270108100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'game_barcode : un code peut porter plusieurs jeux (Behind et Behind: Purple), clé (code, game_id)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_barcode DROP CONSTRAINT IF EXISTS game_barcode_pkey');
        $this->addSql('ALTER TABLE game_barcode ADD PRIMARY KEY (code, game_id)');
    }

    public function down(Schema $schema): void
    {
        // Un code qui porte plusieurs jeux n'en garde qu'un (le plus ancien) pour rétablir l'unicité.
        $this->addSql('DELETE FROM game_barcode a USING game_barcode b WHERE a.code = b.code AND (a.created_at, a.game_id) > (b.created_at, b.game_id)');
        $this->addSql('ALTER TABLE game_barcode DROP CONSTRAINT IF EXISTS game_barcode_pkey');
        $this->addSql('ALTER TABLE game_barcode ADD PRIMARY KEY (code)');
    }
}
