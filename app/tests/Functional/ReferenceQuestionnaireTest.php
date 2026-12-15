<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F20 : questionnaire « Lesquels as-tu aimés ? » (aucune écriture nouvelle : mêmes routes que F08 et F16). */
final class ReferenceQuestionnaireTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /** @param list<string> $familles */
    private function jeu(string $nom, array $familles = []): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[]', FALSE, '[]', ?, '[]', NOW())",
            ['zq'.md5($nom), $nom, json_encode($familles)],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }

    private function verdict(string $email, int $jeu): ?array
    {
        $row = $this->conn()->fetchAssociative(
            'SELECT f.verdict, f.source FROM game_feedback f JOIN app_user u ON u.id = f.user_id WHERE u.email = ? AND f.game_id = ?',
            [$email, $jeu],
        );

        return false === $row ? null : $row;
    }

    private function possede(string $email, int $jeu): bool
    {
        return (bool) $this->conn()->fetchOne(
            'SELECT 1 FROM user_game ug JOIN app_user u ON u.id = ug.user_id WHERE u.email = ? AND ug.game_id = ?',
            [$email, $jeu],
        );
    }

    /** F20-S01 (côté API : trois jeux aimés = trois verdicts, vus par la liste F19) et F20-S02 (décocher retire) */
    public function testAimerPoseLeVerdictEtDecocherLeRetire(): void
    {
        $client = static::createClient();
        $email = 'q-s01@example.test';
        $token = $this->register($client, $email);
        $ids = [$this->jeu('Zzq S01 A'), $this->jeu('Zzq S01 B'), $this->jeu('Zzq S01 C')];
        $this->conn()->executeStatement('INSERT INTO reference_game (game_id, position) VALUES (?, 1), (?, 2), (?, 3)', $ids);

        foreach ($ids as $id) {
            $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_liked'], $token);
            self::assertResponseIsSuccessful();
            self::assertSame(['verdict' => 'played_liked', 'source' => 'user'], $this->verdict($email, $id));
        }
        $liste = $this->call($client, 'GET', '/api/reference-games', token: $token);
        self::assertSame([true, true, true], array_column($liste, 'liked'));

        $this->call($client, 'DELETE', "/api/games/{$ids[0]}/feedback", token: $token);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->verdict($email, $ids[0]));
        $liste = $this->call($client, 'GET', '/api/reference-games', token: $token);
        self::assertSame([false, true, true], array_column($liste, 'liked'));
    }

    /** F20-S03 */
    public function testAimerRemplaceUnAutreVerdict(): void
    {
        $client = static::createClient();
        $email = 'q-s03@example.test';
        $token = $this->register($client, $email);
        $id = $this->jeu('Zzq S03');

        $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_meh'], $token);
        $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_liked'], $token);

        self::assertSame('played_liked', $this->verdict($email, $id)['verdict']);
        self::assertSame(1, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM game_feedback f JOIN app_user u ON u.id = f.user_id WHERE u.email = ?', [$email]));
    }

    /** F20-S04 */
    public function testPossederNEstPasAimerEtAimerNAjoutePasALaLudotheque(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'q-s04@example.test');
        $possede = $this->jeu('Zzq S04 Possede');
        $aime = $this->jeu('Zzq S04 Aime');

        $this->call($client, 'PUT', "/api/library/$possede", null, $token);
        self::assertResponseIsSuccessful();
        $this->call($client, 'PUT', "/api/games/$aime/feedback", ['verdict' => 'played_liked'], $token);

        self::assertTrue($this->possede('q-s04@example.test', $possede));
        self::assertNull($this->verdict('q-s04@example.test', $possede));
        self::assertFalse($this->possede('q-s04@example.test', $aime));
        self::assertNotNull($this->verdict('q-s04@example.test', $aime));
    }

    /** F20-S05 : un jeu aimé portant une famille sort le membre du démarrage à froid. */
    public function testUnJeuAimeAvecUneFamilleSortDuDemarrageAFroid(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'q-s05@example.test');
        $id = $this->jeu('Zzq S05', ['cooperatif']);

        self::assertTrue($this->call($client, 'GET', '/api/games/home-reco', token: $token)['coldStart']);

        $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_liked'], $token);

        self::assertFalse($this->call($client, 'GET', '/api/games/home-reco', token: $token)['coldStart']);
    }

    /** F20-S08 : le plafond de 120 écritures par heure s'applique à « Je l'ai » (le retour de goût n'a pas de plafond propre). */
    public function testLe121eAjoutALaLudothequeRecoitUn429(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'q-s08@example.test');
        $id = $this->jeu('Zzq S08');

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 0 === $i % 2 ? 'DELETE' : 'PUT', "/api/library/$id", null, $token);
        }
        $this->call($client, 'PUT', "/api/library/$id", null, $token);

        self::assertResponseStatusCodeSame(429);
    }

    /** F20-S10 */
    public function testUnAnonymeNEcritRien(): void
    {
        $client = static::createClient();
        $id = $this->jeu('Zzq S10');

        $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_liked']);
        self::assertResponseStatusCodeSame(401);
        $this->call($client, 'DELETE', "/api/games/$id/feedback");
        self::assertResponseStatusCodeSame(401);
        $this->call($client, 'PUT', "/api/library/$id");
        self::assertResponseStatusCodeSame(401);
        $this->call($client, 'DELETE', "/api/library/$id");
        self::assertResponseStatusCodeSame(401);
    }
}
