<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F31 : noter le jeu en déclarant une partie (`gameRating` de `POST /api/sessions`). */
final class SessionRatingTest extends ApiTestCase
{
    /** F31-S01 */
    public function testLaPartieFixeLaNoteDuJeuNonNote(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sr-s01@example.test');
        $jeu = $this->creerJeu('Zzsr S01');

        $partie = $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 3, 'rating' => 5, 'gameRating' => 8], $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(5, $partie['rating']);
        self::assertSame(8.0, $this->effective($this->uid('sr-s01@example.test'), $jeu));
        self::assertEquals(8, $this->call($client, 'GET', "/api/games/$jeu", token: $token)['myRating']);
    }

    /** F31-S02 : note saisie, puis note importée, jamais écrasées. */
    public function testUneNoteExistanteEstIgnoreeSansErreur(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sr-s02@example.test');
        $uid = $this->uid('sr-s02@example.test');
        $saisi = $this->creerJeu('Zzsr S02a');
        $importe = $this->creerJeu('Zzsr S02b');
        $this->call($client, 'PUT', "/api/games/$saisi/rating", ['rating' => 6], $token);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES (?, ?, 7.5)', [$uid, $importe]);

        foreach ([$saisi, $importe] as $jeu) {
            $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2, 'gameRating' => 9], $token);
            self::assertResponseStatusCodeSame(201);
        }

        self::assertSame(6.0, $this->effective($uid, $saisi));
        self::assertSame(7.5, $this->effective($uid, $importe));
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_rating WHERE user_id = ? AND game_id = ?', [$uid, $importe]));
        self::assertSame(2, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_session WHERE user_id = ?', [$uid]));
    }

    /** F31-S03 */
    public function testLesLimitesDeGameRating(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sr-s03@example.test');
        $uid = $this->uid('sr-s03@example.test');

        foreach ([1, 7.5, 10] as $ok) {
            $jeu = $this->creerJeu('Zzsr S03 ok '.$ok);
            $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2, 'gameRating' => $ok], $token);
            self::assertResponseStatusCodeSame(201, "$ok accepté");
            self::assertSame((float) $ok, $this->effective($uid, $jeu));
        }

        $avant = (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_session WHERE user_id = ?', [$uid]);
        foreach ([0, 11, 7.3, 'x', '8', true] as $ko) {
            $jeu = $this->creerJeu('Zzsr S03 ko '.json_encode($ko));
            $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2, 'gameRating' => $ko], $token);
            self::assertResponseStatusCodeSame(422, 'refusé : '.json_encode($ko));
            self::assertNull($this->effective($uid, $jeu));
        }
        self::assertSame($avant, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_session WHERE user_id = ?', [$uid]));
    }

    /** F31-S04 */
    public function testSansGameRatingLeJeuResteNonNote(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sr-s04@example.test');
        $jeu = $this->creerJeu('Zzsr S04');

        $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 4, 'rating' => 1], $token);

        self::assertResponseStatusCodeSame(201);
        self::assertNull($this->effective($this->uid('sr-s04@example.test'), $jeu));
    }

    /** F31-S05 : la note ne peut pas s'écrire, la partie non plus. */
    public function testUnEchecDeLaNoteAnnuleLaPartie(): void
    {
        $client = static::createClient();
        $client->catchExceptions(true);
        $token = $this->register($client, 'sr-s05@example.test');
        $uid = $this->uid('sr-s05@example.test');
        $jeu = $this->creerJeu('Zzsr S05');
        $this->conn()->executeStatement("CREATE FUNCTION zz_f31_refus() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refus F31'; END \$\$");
        $this->conn()->executeStatement('CREATE TRIGGER zz_f31 BEFORE INSERT ON game_rating FOR EACH ROW EXECUTE FUNCTION zz_f31_refus()');

        $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2, 'gameRating' => 8], $token);

        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_session WHERE user_id = ?', [$uid]));
        self::assertNull($this->effective($uid, $jeu));
    }

    /** F31 : la note du jeu et l'avis sur la partie sont indépendants. */
    public function testAvisEtNoteDuJeuSontIndependants(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sr-ind@example.test');
        $uid = $this->uid('sr-ind@example.test');
        $a = $this->creerJeu('Zzsr Ind a');
        $b = $this->creerJeu('Zzsr Ind b');

        $this->call($client, 'POST', '/api/sessions', ['gameId' => $a, 'playersCount' => 2, 'rating' => 5, 'gameRating' => 4], $token);
        $this->call($client, 'POST', '/api/sessions', ['gameId' => $b, 'playersCount' => 2, 'rating' => 1, 'gameRating' => 9], $token);

        self::assertSame(4.0, $this->effective($uid, $a));
        self::assertSame(9.0, $this->effective($uid, $b));
        self::assertSame([5, 1], array_map('intval', $this->conn()->fetchFirstColumn('SELECT rating FROM game_session WHERE user_id = ? ORDER BY id', [$uid])));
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
            ['zzsr'.md5($nom), $nom],
        );

        return (int) $this->conn()->lastInsertId();
    }
}
