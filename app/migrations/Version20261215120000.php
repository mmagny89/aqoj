<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F04 : Force Commitment et Handicaps, absentes du §4, classées neutres (aucun verbe)';
    }

    public function up(Schema $schema): void
    {
        // Neutre explicite = ligne sans verbe ni attribut : la mécanique n'est plus « à classer ».
        foreach (['Force Commitment', 'Handicaps'] as $mechanic) {
            $this->addSql(
                'INSERT INTO mechanic_mapping (bgg_mechanic, action, attribute) VALUES (?, NULL, NULL) ON CONFLICT (bgg_mechanic) DO NOTHING',
                [$mechanic]
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM mechanic_mapping WHERE bgg_mechanic IN ('Force Commitment', 'Handicaps') AND action IS NULL AND attribute IS NULL");
    }
}
