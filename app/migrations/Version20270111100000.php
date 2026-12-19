<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270111100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recherche des jeux : index trigramme sur le titre, le titre original et les noms alternatifs (sans accents ni casse)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        // unaccent() n'est que STABLE : un index exige une fonction IMMUTABLE. Le dictionnaire est
        // qualifié par son schéma pour que la fonction survive à pg_dump / pg_restore (search_path vidé).
        $this->addSql("CREATE OR REPLACE FUNCTION public.f_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS \$\$ SELECT public.unaccent('public.unaccent', \$1) \$\$");
        // Les expressions doivent être celles de GameRepository::searchByName, au caractère près.
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_game_name_trgm ON game USING GIN (public.f_unaccent(LOWER(name)) gin_trgm_ops)');
        $this->addSql("CREATE INDEX IF NOT EXISTS idx_game_name_original_trgm ON game USING GIN (public.f_unaccent(LOWER(COALESCE(name_original, ''))) gin_trgm_ops)");
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_game_alt_names_trgm ON game USING GIN (public.f_unaccent(LOWER(alt_names::text)) gin_trgm_ops)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_game_alt_names_trgm');
        $this->addSql('DROP INDEX IF EXISTS idx_game_name_original_trgm');
        $this->addSql('DROP INDEX IF EXISTS idx_game_name_trgm');
        $this->addSql('DROP FUNCTION IF EXISTS public.f_unaccent(text)');
        // L'extension unaccent préexistait (Version20261009210000) : on ne la retire pas. pg_trgm, ajoutée ici, l'est.
        $this->addSql('DROP EXTENSION IF EXISTS pg_trgm');
    }
}
