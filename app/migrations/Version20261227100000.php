<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * F22 revue : un conseil de l'association s'adresse à tous. Les conseils adressés à un membre sont retirés ;
 * la colonne `recipient_id` reste (nulle partout), pour ne pas toucher aux index ni à la lecture F23.
 */
final class Version20261227100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retire les conseils adressés à un seul membre (association_recommendation.recipient_id non nul)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM association_recommendation WHERE recipient_id IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Les lignes supprimées ne se reconstituent pas.
    }
}
