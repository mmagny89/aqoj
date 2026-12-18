<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retours automatiques : la note effective (saisie, sinon importée) décide, et une note saisie recalcule le retour';
    }

    public function up(Schema $schema): void
    {
        // Même règle qu'en Version20261121140000, mais la note lue est celle de la vue user_game_rating_effective (F29).
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION game_feedback_sync_auto(p_user integer, p_game integer) RETURNS void AS $$
            DECLARE
                v text := NULL;
                n double precision;
            BEGIN
                IF p_user IS NULL THEN
                    RETURN;
                END IF;
                IF EXISTS (SELECT 1 FROM game_feedback WHERE user_id = p_user AND game_id = p_game AND source = 'user') THEN
                    RETURN;
                END IF;

                SELECT rating::double precision INTO n FROM user_game_rating_effective WHERE user_id = p_user AND game_id = p_game;

                IF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game) THEN
                    IF n IS NOT NULL AND n >= 7 THEN
                        v := 'played_liked';
                    ELSIF n IS NOT NULL AND n > 0 AND n < 5 THEN
                        v := 'played_meh';
                    ELSIF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game AND rating = 5) THEN
                        v := 'played_liked';
                    ELSIF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game AND rating = 1) THEN
                        v := 'played_meh';
                    END IF;
                END IF;

                IF v IS NULL THEN
                    DELETE FROM game_feedback WHERE user_id = p_user AND game_id = p_game AND source = 'auto';
                ELSE
                    INSERT INTO game_feedback (user_id, game_id, verdict, source) VALUES (p_user, p_game, v, 'auto')
                    ON CONFLICT (user_id, game_id) DO UPDATE SET verdict = EXCLUDED.verdict, created_at = NOW();
                END IF;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION game_rating_sync_auto() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    PERFORM game_feedback_sync_auto(OLD.user_id, OLD.game_id);
                    RETURN OLD;
                END IF;
                PERFORM game_feedback_sync_auto(NEW.user_id, NEW.game_id);
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        $this->addSql('DROP TRIGGER IF EXISTS trg_game_rating_sync_auto ON game_rating');
        $this->addSql('CREATE TRIGGER trg_game_rating_sync_auto AFTER INSERT OR UPDATE OF rating OR DELETE ON game_rating FOR EACH ROW EXECUTE FUNCTION game_rating_sync_auto()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER IF EXISTS trg_game_rating_sync_auto ON game_rating');
        $this->addSql('DROP FUNCTION IF EXISTS game_rating_sync_auto()');
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION game_feedback_sync_auto(p_user integer, p_game integer) RETURNS void AS $$
            DECLARE
                v text := NULL;
                n double precision;
            BEGIN
                IF p_user IS NULL THEN
                    RETURN;
                END IF;
                IF EXISTS (SELECT 1 FROM game_feedback WHERE user_id = p_user AND game_id = p_game AND source = 'user') THEN
                    RETURN;
                END IF;

                SELECT bgg_user_rating INTO n FROM user_game WHERE user_id = p_user AND game_id = p_game;

                IF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game) THEN
                    IF n IS NOT NULL AND n >= 7 THEN
                        v := 'played_liked';
                    ELSIF n IS NOT NULL AND n > 0 AND n < 5 THEN
                        v := 'played_meh';
                    ELSIF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game AND rating = 5) THEN
                        v := 'played_liked';
                    ELSIF EXISTS (SELECT 1 FROM game_session WHERE user_id = p_user AND game_id = p_game AND rating = 1) THEN
                        v := 'played_meh';
                    END IF;
                END IF;

                IF v IS NULL THEN
                    DELETE FROM game_feedback WHERE user_id = p_user AND game_id = p_game AND source = 'auto';
                ELSE
                    INSERT INTO game_feedback (user_id, game_id, verdict, source) VALUES (p_user, p_game, v, 'auto')
                    ON CONFLICT (user_id, game_id) DO UPDATE SET verdict = EXCLUDED.verdict, created_at = NOW();
                END IF;
            END;
            $$ LANGUAGE plpgsql
        SQL);
    }
}
