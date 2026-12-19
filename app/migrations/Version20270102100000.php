<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nom affiché unique : app_user.display_name porte le nom, repris des anciennes saisies ; wish_sharing et explainer ne le copient plus';
    }

    public function up(Schema $schema): void
    {
        // Un compte qui n'avait pas de nom n'était pas proposable comme invité (F24) : le nom repris d'une autre saisie
        // ne doit pas l'y inscrire sans qu'il l'ait décidé, d'où `group_listing_refused` à vrai pour ces comptes.
        $this->addSql(<<<'SQL'
            UPDATE app_user u
               SET display_name = COALESCE(
                       (SELECT ws.display_name FROM wish_sharing ws WHERE ws.user_id = u.id),
                       (SELECT e.display_name FROM explainer e WHERE e.user_id = u.id ORDER BY e.created_at DESC, e.game_id DESC LIMIT 1)),
                   group_listing_refused = TRUE
             WHERE u.display_name IS NULL
               AND (EXISTS (SELECT 1 FROM wish_sharing ws WHERE ws.user_id = u.id)
                    OR EXISTS (SELECT 1 FROM explainer e WHERE e.user_id = u.id))
            SQL);
        $this->addSql('ALTER TABLE wish_sharing ALTER COLUMN display_name DROP NOT NULL');
        $this->addSql('ALTER TABLE explainer ALTER COLUMN display_name DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE wish_sharing ws SET display_name = COALESCE((SELECT u.display_name FROM app_user u WHERE u.id = ws.user_id), \'Membre\') WHERE ws.display_name IS NULL');
        $this->addSql('UPDATE explainer e SET display_name = COALESCE((SELECT u.display_name FROM app_user u WHERE u.id = e.user_id), \'Membre\') WHERE e.display_name IS NULL');
        $this->addSql('ALTER TABLE wish_sharing ALTER COLUMN display_name SET NOT NULL');
        $this->addSql('ALTER TABLE explainer ALTER COLUMN display_name SET NOT NULL');
    }
}
