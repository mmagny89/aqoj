<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;

/** Correctifs de la revue du projet entier (jeton orphelin, saisie des parties, plafonds, export). */
final class RevueProjetTest extends ApiTestCase
{
    // Un jeton dont le compte a disparu laisse la requête anonyme : la connexion d'un autre compte reste possible
    public function testUnJetonDunCompteSupprimeNeBloquePasLaConnexion(): void
    {
        $client = static::createClient();
        $orphelin = $this->register($client, 'orphelin@example.test');
        $this->register($client, 'vivant@example.test');
        static::getContainer()->get(Connection::class)->executeStatement('DELETE FROM app_user WHERE email = ?', ['orphelin@example.test']);

        $this->call($client, 'GET', '/api/auth/me', token: $orphelin);
        self::assertResponseStatusCodeSame(401);

        $connexion = $this->call($client, 'POST', '/api/auth/login', ['email' => 'vivant@example.test', 'password' => 'mot-de-passe-solide'], $orphelin);
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('token', $connexion);

        $this->call($client, 'POST', '/api/auth/login', ['email' => 'vivant@example.test', 'password' => 'faux'], $orphelin);
        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function partiesInvalides(): iterable
    {
        yield 'joueurs négatifs' => [['playersCount' => -3]];
        yield 'joueurs énormes' => [['playersCount' => 99999999999]];
        yield 'joueurs texte' => [['playersCount' => 'beaucoup']];
        yield 'avis hors plage' => [['playersCount' => 3, 'rating' => 5000]];
        yield 'avis zéro' => [['playersCount' => 3, 'rating' => 0]];
        yield 'note tableau' => [['playersCount' => 3, 'note' => ['x']]];
        yield 'note trop longue' => [['playersCount' => 3, 'note' => str_repeat('a', 2001)]];
        yield 'contexte trop long' => [['playersCount' => 3, 'context' => str_repeat('a', 101)]];
        yield 'date tableau' => [['playersCount' => 3, 'playedAt' => ['2026-01-01']]];
        yield 'date illisible' => [['playersCount' => 3, 'playedAt' => 'pas une date']];
        yield 'date future' => [['playersCount' => 3, 'playedAt' => '2999-01-01']];
        yield 'jeu tableau' => [['playersCount' => 3, 'gameId' => [1]]];
    }

    /** @param array<string, mixed> $corps */
    #[DataProvider('partiesInvalides')]
    public function testUnePartieInvalideEstRefuseeSansRienEcrire(array $corps): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'partie-invalide@example.test');
        $jeu = $this->jeu('Zzrev Partie');

        $this->call($client, 'POST', '/api/sessions', array_merge(['gameId' => $jeu], $corps), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM game_session WHERE game_id = ?', [$jeu]));
    }

    public function testUnePartieValideEstEnregistree(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'partie-valide@example.test');
        $jeu = $this->jeu('Zzrev Valide');

        $partie = $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 4, 'rating' => 4, 'note' => 'Belle soirée', 'context' => 'Asso', 'playedAt' => date('Y-m-d')], $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(4, $partie['playersCount']);
    }

    public function testLaSaisieDePartiesEstPlafonnee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'partie-plafond@example.test');
        $jeu = $this->jeu('Zzrev Plafond');

        for ($i = 0; $i < 120; ++$i) {
            $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2], $token);
        }
        self::assertResponseStatusCodeSame(201);

        $this->call($client, 'POST', '/api/sessions', ['gameId' => $jeu, 'playersCount' => 2], $token);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    public function testLaSuppressionDeCompteEstPlafonneeEtLeCompteSurvit(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'suppression-plafond@example.test');

        $statuts = [];
        for ($i = 0; $i < 8; ++$i) {
            $this->call($client, 'DELETE', '/api/user/account', ['password' => 'essai-'.$i], $token);
            $statuts[] = $client->getResponse()->getStatusCode();
        }

        self::assertSame(403, $statuts[0]);
        self::assertSame(429, end($statuts));
        // Même le bon mot de passe est refusé une fois le plafond atteint.
        $this->call($client, 'DELETE', '/api/user/account', ['password' => 'mot-de-passe-solide'], $token);
        self::assertResponseStatusCodeSame(429);
        $this->call($client, 'GET', '/api/auth/me', token: $token);
        self::assertResponseIsSuccessful();
    }

    public function testLExportContientLesRetoursSurLesJeux(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'export-retours@example.test');
        $jeu = $this->jeu('Zzrev Retour');
        $this->call($client, 'PUT', '/api/games/'.$jeu.'/feedback', ['verdict' => 'want_to_play'], $token);
        self::assertResponseIsSuccessful();

        $export = $this->call($client, 'GET', '/api/user/export', token: $token);

        self::assertCount(1, $export['feedback']);
        self::assertSame('Zzrev Retour', $export['feedback'][0]['name']);
        self::assertSame('want_to_play', $export['feedback'][0]['verdict']);
        self::assertSame('user', $export['feedback'][0]['source']);
    }

    public function testLeRepliBggDeLaRechercheEstPlafonneParMembre(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'repli-bgg@example.test');
        $id = (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT id FROM app_user WHERE email = ?', ['repli-bgg@example.test']);
        $client->disableReboot();
        $bgg = static::getContainer()->get('test.bgg_http_client');

        $this->call($client, 'GET', '/api/games/search?q=zzrevun'.uniqid(), token: $token);
        self::assertGreaterThan(0, $bgg->getRequestsCount(), 'le repli appelle BGG tant que le plafond n\'est pas atteint');
        $avant = $bgg->getRequestsCount();

        static::getContainer()->get('limiter.bgg_search_fallback')->create((string) $id)->consume(19); // 1 déjà pris par la première recherche
        $this->call($client, 'GET', '/api/games/search?q=zzrevdeux'.uniqid(), token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame($avant, $bgg->getRequestsCount(), 'plafond atteint : aucun appel BGG de plus');
    }

    private function jeu(string $nom): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, expansion_bgg_ids, created_at) VALUES (?, ?, '[]', '[]', '[]', '[]', '[]', NOW())",
            ['zrv'.md5($nom), $nom],
        );

        return (int) $conn->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }
}
