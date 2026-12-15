<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Repository\UserGameRepository;
use App\Service\BggApiService;
use Doctrine\DBAL\Connection;

/** F08 : « Je l'ai » / « Je ne l'ai plus » (`PUT` et `DELETE /api/library/{gameId}`). */
final class LibraryOwnershipTest extends ApiTestCase
{
    /** F08-S01 */
    public function testJeLaiPoseUneLigneManualEtLeJeuEstPossede(): void
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ACCEPT', 'application/json');
        $token = $this->register($client, 'jelai-s01@example.test');
        $jeu = $this->jeu('Zzjl S01');

        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['manual' => 1], $this->origines('jelai-s01@example.test'));
        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $token);
        self::assertTrue($fiche['owned']);
        $liste = $this->call($client, 'GET', '/api/games/search?q=Zzjl+S01', null, $token);
        self::assertTrue(array_values($liste)[0]['owned']);
    }

    /** F08-S02 */
    public function testJeNeLaiPlusSupprimeLaLigne(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s02@example.test');
        $jeu = $this->jeu('Zzjl S02');
        $this->posseder('jelai-s02@example.test', $jeu, 'manual');

        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $token);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->origines('jelai-s02@example.test'));
        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $token);
        self::assertFalse($fiche['owned']);
    }

    /** F08-S03 */
    public function testJeLaiDeuxFoisNeDoublePasEtGardeLOrigine(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s03@example.test');
        $jeu = $this->jeu('Zzjl S03');
        $this->posseder('jelai-s03@example.test', $jeu, 'bgg');

        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $token);
        self::assertResponseStatusCodeSame(200);
        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $token);
        self::assertResponseStatusCodeSame(200);

        self::assertSame(['bgg' => 1], $this->origines('jelai-s03@example.test'));
    }

    /** F08-S04 */
    public function testJeNeLaiPlusSurUnJeuAbsentRepond204(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s04@example.test');
        $jeu = $this->jeu('Zzjl S04');

        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $token);
        self::assertResponseStatusCodeSame(204);
        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->origines('jelai-s04@example.test'));
    }

    /** F08-S05 */
    public function testLeRetraitDUnJeuBggEstPossibleEtLeReimportLeRemet(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'jelai-s05@example.test');
        $jeu = $this->jeu('Zzjl S05');
        $this->posseder('jelai-s05@example.test', $jeu, 'bgg');

        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->origines('jelai-s05@example.test'));

        $bgg = $this->createStub(BggApiService::class);
        $bgg->method('fetchCollection')->willReturn([
            ['bggId' => $this->bggId($jeu), 'userRating' => null, 'isExpansion' => false],
        ]);
        static::getContainer()->set(BggApiService::class, $bgg);
        $this->call($client, 'POST', '/api/bgg/import', ['username' => 'Kiki'], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['bgg' => 1], $this->origines('jelai-s05@example.test'));
    }

    /** F08-S06 */
    public function testUnJeuInconnuRepond404(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s06@example.test');

        $this->call($client, 'PUT', '/api/library/987654321', null, $token);
        self::assertResponseStatusCodeSame(404);
        $this->call($client, 'DELETE', '/api/library/987654321', null, $token);
        self::assertResponseStatusCodeSame(404);
    }

    /** F08-S07 */
    public function testAnonymeRefuseEtChaqueMembreNeToucheQueSaLudotheque(): void
    {
        $client = static::createClient();
        $tokenA = $this->register($client, 'jelai-s07a@example.test');
        $this->register($client, 'jelai-s07b@example.test');
        $jeu = $this->jeu('Zzjl S07');
        $this->posseder('jelai-s07b@example.test', $jeu, 'manual');

        $this->call($client, 'PUT', '/api/library/'.$jeu);
        self::assertResponseStatusCodeSame(401);
        $this->call($client, 'DELETE', '/api/library/'.$jeu);
        self::assertResponseStatusCodeSame(401);

        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $tokenA);
        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $tokenA);

        self::assertSame([], $this->origines('jelai-s07a@example.test'));
        self::assertSame(['manual' => 1], $this->origines('jelai-s07b@example.test'));
    }

    /** F08-S08 */
    public function testLe121eAppelDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s08@example.test');
        $jeu = $this->jeu('Zzjl S08');

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 0 === $i % 2 ? 'DELETE' : 'PUT', '/api/library/'.$jeu, null, $token);
            self::assertLessThan(300, $client->getResponse()->getStatusCode(), "appel $i");
        }
        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $token);

        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($client->getResponse()->headers->get('Retry-After'));
    }

    /** F08-S09 : deux ajouts concurrents se résolvent par la clé unique, une seule ligne reste. */
    public function testDeuxAjoutsSimultanesNeLaissentQuUneLigne(): void
    {
        $client = static::createClient();
        $this->register($client, 'jelai-s09@example.test');
        $jeu = $this->jeu('Zzjl S09');
        $user = static::getContainer()->get(\App\Repository\UserRepository::class)->findByEmail('jelai-s09@example.test');
        $repo = static::getContainer()->get(UserGameRepository::class);

        self::assertTrue($repo->addManual($user, $jeu));
        self::assertFalse($repo->addManual($user, $jeu), 'le second ajout tombe sur la clé unique, sans erreur');

        self::assertSame(['manual' => 1], $this->origines('jelai-s09@example.test'));
    }

    /** F08-S10 */
    public function testLesPreferencesSontRecalculeesApresChaqueEcriture(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s10@example.test');
        $jeu = $this->jeu('Zzjl S10', '["cooperatif"]');

        $this->call($client, 'PUT', '/api/library/'.$jeu, null, $token);
        self::assertSame(['cooperatif'], $this->familles('jelai-s10@example.test'));

        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $token);
        self::assertSame([], $this->familles('jelai-s10@example.test'));
    }

    /** F08-S12 */
    public function testUneExtensionSePossedeSansSonJeuDeBase(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'jelai-s12@example.test');
        $ext = $this->jeu('Zzjl S12 Extension');
        static::getContainer()->get(Connection::class)->executeStatement('UPDATE game SET is_expansion = true WHERE id = ?', [$ext]);

        $this->call($client, 'PUT', '/api/library/'.$ext, null, $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['manual' => 1], $this->origines('jelai-s12@example.test'));
    }

    private function jeu(string $nom, string $familles = '[]'): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, created_at) VALUES (?, ?, '[]', '[]', '[]', ?, NOW())",
            ['zzjl'.md5($nom), $nom, $familles],
        );

        return (int) $conn->lastInsertId();
    }

    private function bggId(int $jeu): string
    {
        return (string) static::getContainer()->get(Connection::class)->fetchOne('SELECT bgg_id FROM game WHERE id = ?', [$jeu]);
    }

    private function posseder(string $email, int $jeu, string $origine): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, origin) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, ?)',
            [$email, $jeu, $origine],
        );
    }

    /** @return array<string, int> origine => nombre de lignes */
    private function origines(string $email): array
    {
        $rows = static::getContainer()->get(Connection::class)->fetchAllKeyValue(
            'SELECT origin, COUNT(*) FROM user_game WHERE user_id = (SELECT id FROM app_user WHERE email = ?) GROUP BY origin',
            [$email],
        );

        return array_map('intval', $rows);
    }

    /** @return list<string> */
    private function familles(string $email): array
    {
        $json = static::getContainer()->get(Connection::class)->fetchOne(
            'SELECT ranked_families FROM user_preference WHERE user_id = (SELECT id FROM app_user WHERE email = ?)',
            [$email],
        );

        return false === $json ? [] : json_decode((string) $json, true, flags: \JSON_THROW_ON_ERROR);
    }
}
