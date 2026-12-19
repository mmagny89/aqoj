<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

/** F29 : notes des jeux (table, note effective, API). */
final class GameRatingTest extends ApiTestCase
{
    /** F29-S01 */
    public function testLaNoteSeCreePuisSeRemplace(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s01@example.test');
        $jeu = $this->creerJeu('Zzgr S01');

        $rep = $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 8], $token);
        self::assertResponseIsSuccessful();
        self::assertEquals(['rating' => 8, 'source' => 'member'], $rep);
        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 6], $token);

        $lignes = $this->conn()->fetchAllAssociative('SELECT rating FROM game_rating WHERE game_id = ?', [$jeu]);
        self::assertCount(1, $lignes);
        self::assertEquals(6.0, $lignes[0]['rating']);
    }

    /** F29-S02 */
    public function testLesLimitesDeLaNote(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s02@example.test');
        $jeu = $this->creerJeu('Zzgr S02');

        foreach ([1, 7.5, 10] as $ok) {
            $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => $ok], $token);
            self::assertResponseStatusCodeSame(200, "$ok accepté");
        }
        foreach ([0, 10.5, 7.3, '8', true, null] as $ko) {
            $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => $ko], $token);
            self::assertResponseStatusCodeSame(422, 'refusé : '.json_encode($ko));
        }
        $this->call($client, 'PUT', '/api/games/999999999/rating', ['rating' => 5], $token);
        self::assertResponseStatusCodeSame(404);
    }

    /** F29-S03 */
    public function testLaBaseRefuseLesNotesInvalides(): void
    {
        $client = static::createClient();
        $this->register($client, 'note-s03@example.test');
        $jeu = $this->creerJeu('Zzgr S03');
        $uid = $this->uid('note-s03@example.test');

        foreach ([0, 11, 7.3, null] as $valeur) {
            $this->conn()->executeStatement('SAVEPOINT f29');
            try {
                $this->conn()->executeStatement('INSERT INTO game_rating (user_id, game_id, rating) VALUES (?, ?, ?)', [$uid, $jeu, $valeur]);
                self::fail('La base aurait dû refuser '.json_encode($valeur));
            } catch (DbalException) {
                // Une violation invalide la transaction de test : on revient au point de reprise.
                $this->conn()->executeStatement('ROLLBACK TO SAVEPOINT f29');
            }
        }
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_rating WHERE user_id = ?', [$uid]));
    }

    /** F29-S04 */
    public function testLaNoteSaisiePrimeSurLaNoteImportee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s04@example.test');
        $jeu = $this->creerJeu('Zzgr S04');
        $uid = $this->uid('note-s04@example.test');
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 7.5)', [$uid, $jeu]);

        self::assertSame(7.5, $this->effective($uid, $jeu));
        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $token);
        self::assertSame(7.5, $fiche['myRating']);
        self::assertSame('import', $fiche['myRatingSource']);

        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 4], $token);
        self::assertSame(4.0, $this->effective($uid, $jeu));
        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $token);
        self::assertEquals(4, $fiche['myRating']);
        self::assertSame('member', $fiche['myRatingSource']);
        self::assertSame(7.5, $fiche['bggUserRating']);
    }

    /** Moyenne de la plateforme : notes saisies et importées confondues, nombre de votants, sans identité, dès le premier votant. */
    public function testLaFicheRendLaMoyenneDeLaPlateformeDesLePremierVote(): void
    {
        $client = static::createClient();
        $a = $this->register($client, 'note-moy-a@example.test');
        $this->register($client, 'note-moy-b@example.test');
        $this->register($client, 'note-moy-c@example.test');
        $jeu = $this->creerJeu('Zzgr Moyenne');

        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $a);
        self::assertNull($fiche['platformRating']);
        self::assertSame(0, $fiche['platformRatingCount']);

        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 8], $a);

        // Un seul votant : la note de l'asso s'affiche déjà.
        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $a);
        self::assertEquals(8.0, $fiche['platformRating']);
        self::assertSame(1, $fiche['platformRatingCount']);

        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 5.5)', [$this->uid('note-moy-b@example.test'), $jeu]);

        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $a);
        self::assertSame(6.8, $fiche['platformRating']);
        self::assertSame(2, $fiche['platformRatingCount']);

        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 7)', [$this->uid('note-moy-c@example.test'), $jeu]);

        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $a);
        self::assertSame(6.8, $fiche['platformRating']);
        self::assertSame(3, $fiche['platformRatingCount']);
        self::assertStringNotContainsString('note-moy', (string) $client->getResponse()->getContent());
    }

    /** F29-S05 */
    public function testRejouerUnImportNeChangePasLaNoteSaisie(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s05@example.test');
        $jeu = $this->creerJeu('Zzgr S05');
        $uid = $this->uid('note-s05@example.test');

        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 3.5], $token);
        $this->call($client, 'POST', '/api/myludo/import', ['items' => [['gameId' => $jeu, 'rating' => 9]]], $token);
        $this->call($client, 'POST', '/api/myludo/import', ['items' => [['gameId' => $jeu, 'rating' => 9]]], $token);

        self::assertSame(3.5, $this->effective($uid, $jeu));
        self::assertEquals(9.0, $this->conn()->fetchOne('SELECT bgg_user_rating FROM user_game WHERE user_id = ? AND game_id = ?', [$uid, $jeu]));
        self::assertSame(1, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_rating WHERE user_id = ?', [$uid]));
    }

    /** F29-S06 */
    public function testAnonymeRefuseEtNoteInvisiblePourUnAutre(): void
    {
        $client = static::createClient();
        $jeu = $this->creerJeu('Zzgr S06');

        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 5]);
        self::assertResponseStatusCodeSame(401);
        $this->call($client, 'DELETE', "/api/games/$jeu/rating");
        self::assertResponseStatusCodeSame(401);

        $a = $this->register($client, 'note-s06a@example.test');
        $b = $this->register($client, 'note-s06b@example.test');
        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 9], $a);

        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $b);
        self::assertNull($fiche['myRating']);
        self::assertNull($fiche['myRatingSource']);
        self::assertStringNotContainsString('note-s06a', (string) $client->getResponse()->getContent());
    }

    /** F29-S07 */
    public function testLesEcrituresSontPlafonnees(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s07@example.test');
        $jeu = $this->creerJeu('Zzgr S07');

        for ($i = 0; $i < 120; ++$i) {
            $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 1 + ($i % 18) / 2], $token);
            self::assertResponseStatusCodeSame(200);
        }
        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 5], $token);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    /** F29-S08 */
    public function testLaNoteSuitLeCompte(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s08@example.test');
        $jeu = $this->creerJeu('Zzgr S08');
        $uid = $this->uid('note-s08@example.test');
        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 7.5], $token);

        $export = $this->call($client, 'GET', '/api/user/export', token: $token);
        self::assertSame('Zzgr S08', $export['ratings'][0]['name']);
        self::assertSame(7.5, $export['ratings'][0]['rating']);
        // Un jeu noté mais non possédé n'entre pas dans la ludothèque.
        self::assertSame([], $export['collection']);

        $this->call($client, 'DELETE', '/api/user/account', ['password' => 'mot-de-passe-solide'], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_rating WHERE user_id = ?', [$uid]));
    }

    /** F29-S10 */
    public function testSupprimerLaNoteRendLaNoteImportee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s10@example.test');
        $avecImport = $this->creerJeu('Zzgr S10 import');
        $sansImport = $this->creerJeu('Zzgr S10 seul');
        $uid = $this->uid('note-s10@example.test');
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 7.5)', [$uid, $avecImport]);

        $this->call($client, 'PUT', "/api/games/$avecImport/rating", ['rating' => 4], $token);
        $rep = $this->call($client, 'DELETE', "/api/games/$avecImport/rating", token: $token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['rating' => 7.5, 'source' => 'import'], $rep);
        self::assertSame(7.5, $this->effective($uid, $avecImport));

        $this->call($client, 'PUT', "/api/games/$sansImport/rating", ['rating' => 6], $token);
        $rep = $this->call($client, 'DELETE', "/api/games/$sansImport/rating", token: $token);
        self::assertSame(['rating' => null, 'source' => null], $rep);
        self::assertNull($this->effective($uid, $sansImport));
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM user_game WHERE user_id = ? AND game_id = ?', [$uid, $sansImport]));

        $this->call($client, 'DELETE', "/api/games/$sansImport/rating", token: $token);
        self::assertResponseStatusCodeSame(204);
        $this->call($client, 'DELETE', '/api/games/999999999/rating', token: $token);
        self::assertResponseStatusCodeSame(404);
    }

    /** F30-S09 : une note saisie crée le retour « j'ai aimé » / « bof », la note importée reprend la main à la suppression. */
    public function testLaNoteSaisieCommandeLeRetourAutomatique(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'note-s09@example.test');
        $jeu = $this->creerJeu('Zzgr S09');
        $uid = $this->uid('note-s09@example.test');
        $retour = fn () => $this->conn()->fetchOne('SELECT verdict FROM game_feedback WHERE user_id = ? AND game_id = ? AND source = \'auto\'', [$uid, $jeu]);
        $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 3, 'playedAt' => date('Y-m-d'), 'rating' => null], $token);
        self::assertFalse($retour(), 'une partie sans note ne dit rien');

        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 8.5], $token);
        self::assertSame('played_liked', $retour());
        $this->call($client, 'PUT', "/api/games/$jeu/rating", ['rating' => 3], $token);
        self::assertSame('played_meh', $retour());

        // Une note importée basse, une note saisie haute : la saisie décide, puis l'import reprend à la suppression.
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 9)', [$uid, $jeu]);
        self::assertSame('played_meh', $retour(), 'la note saisie (3) prime sur l\'importée (9)');
        $this->call($client, 'DELETE', "/api/games/$jeu/rating", token: $token);
        self::assertSame('played_liked', $retour(), 'la note importée (9) redevient la note effective');

        $this->conn()->executeStatement('UPDATE user_game SET bgg_user_rating = NULL WHERE user_id = ? AND game_id = ?', [$uid, $jeu]);
        self::assertFalse($retour(), 'sans note, le retour automatique disparaît');
    }

    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function uid(string $email): int
    {
        return (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
    }

    private function effective(int $uid, int $jeu): ?float
    {
        $v = $this->conn()->fetchOne('SELECT rating FROM user_game_rating_effective WHERE user_id = ? AND game_id = ?', [$uid, $jeu]);

        return false === $v ? null : (float) $v;
    }

    private function creerJeu(string $nom): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, false, '[]', NOW())",
            ['zzgr'.md5($nom), $nom],
        );

        return (int) $this->conn()->lastInsertId();
    }
}
