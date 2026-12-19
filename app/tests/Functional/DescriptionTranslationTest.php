<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DescriptionTranslationTest extends ApiTestCase
{
    private const EN = "Build a palace.\n\nScore points with your tiles.";

    /** @param list<mixed>|callable $responses */
    private function mockTranslator(KernelBrowser $client, array|callable $responses): MockHttpClient
    {
        // Le conteneur de test doit survivre aux requêtes : sans cela, il redémarre et perd le faux client.
        $client->disableReboot();
        $http = new MockHttpClient($responses);
        static::getContainer()->set('test.translate_http_client', $http);

        return $http;
    }

    public function testUnMembreQuiOuvreLaFicheNeTraduitPasMaisNoteLaDemandeUneSeuleFois(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'traduit@example.test');
        $id = $this->jeu('Zztr Palais', self::EN);
        $http = $this->mockTranslator($client, []);

        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $http->getRequestsCount());
        self::assertNull($fiche['descriptionFr']);
        self::assertTrue($fiche['descriptionFrPending']);
        self::assertSame(self::EN, $fiche['description']);
        $conn = static::getContainer()->get(Connection::class);
        $demande = $conn->fetchOne('SELECT description_fr_requested_at FROM game WHERE id = ?', [$id]);
        self::assertNotFalse($demande);
        self::assertNotNull($demande);
        // Ni tentative ni traduction : le délai d'un jour du worker n'est pas entamé.
        self::assertNull($conn->fetchOne('SELECT description_fr_attempt_at FROM game WHERE id = ?', [$id]));

        // La date de la première demande est gardée.
        $conn->executeStatement("UPDATE game SET description_fr_requested_at = '2020-01-01 00:00:00' WHERE id = ?", [$id]);
        $this->call($client, 'GET', "/api/games/$id", token: $token);
        self::assertStringStartsWith('2020-01-01', (string) $conn->fetchOne('SELECT description_fr_requested_at FROM game WHERE id = ?', [$id]));
        self::assertSame(0, $http->getRequestsCount());
    }

    public function testUnVisiteurAnonymeEstRefuseEtNeDeclenchePasLaTraduction(): void
    {
        $client = static::createClient();
        $id = $this->jeu('Zztr Anonyme', self::EN);
        $http = $this->mockTranslator($client, []);

        $this->call($client, 'GET', "/api/games/$id");

        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, $http->getRequestsCount());
        self::assertNull(static::getContainer()->get(Connection::class)->fetchOne('SELECT description_fr_requested_at FROM game WHERE id = ?', [$id]));
    }

    public function testUneDescriptionFrancaiseNEstPasTraiteeALOuvertureNonPlus(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'francais@example.test');
        $fr = 'Dans ce jeu pour toute la famille, les joueurs sont invités à construire une ville avec des cartes. Le jeu est simple et les parties sont rapides pour les enfants.';
        $id = $this->jeu('Zztr Français', $fr);
        $http = $this->mockTranslator($client, []);

        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $token);

        // Rien ne se traduit à l'ouverture, même une description déjà française : c'est le travail du worker.
        self::assertSame(0, $http->getRequestsCount());
        self::assertNull($fiche['descriptionFr']);
        self::assertTrue($fiche['descriptionFrPending']);
    }

    public function testUneDescriptionChangeeParBggPerdSaTraduction(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'change@example.test');
        $id = $this->jeu('Zztr Change', self::EN);
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement("UPDATE game SET description_fr = 'Construisez un palais.', description_fr_hash = md5(description), description_fr_at = NOW() WHERE id = ?", [$id]);
        self::assertFalse($this->call($client, 'GET', "/api/games/$id", token: $token)['descriptionFrPending']);

        // BGG change la description au passage du resync : la traduction est périmée et masquée.
        $conn->executeStatement("UPDATE game SET description = 'A brand new text.' WHERE id = ?", [$id]);
        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $token);

        self::assertNull($fiche['descriptionFr']);
        self::assertTrue($fiche['descriptionFrPending']);
    }

    public function testLeCataloguePublicNePublieJamaisLaTraduction(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'catalogue-tr@example.test');
        $id = $this->jeu('Zztr Catalogue', self::EN);
        static::getContainer()->get(Connection::class)->executeStatement("UPDATE game SET description_fr = 'Construisez un palais.', description_fr_hash = md5(description), description_fr_at = NOW() WHERE id = ?", [$id]);
        $client->setServerParameter('HTTP_ACCEPT', 'application/json');

        $fiche = $this->call($client, 'GET', '/api/catalogue/games/zztr'.md5('Zztr Catalogue'));

        self::assertResponseIsSuccessful();
        foreach (['descriptionFr', 'descriptionFrHash', 'descriptionFrAt', 'descriptionFrAttemptAt'] as $champ) {
            self::assertArrayNotHasKey($champ, $fiche);
        }
    }

    private function jeu(string $nom, string $description, ?int $rang = null): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, description, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, bgg_rank, action_verbs, source, created_at)
             VALUES (?, ?, ?, 2, 4, 30, 2, '[]', '[\"Dice Rolling\"]', 2020, ?, '[]', 'bgg_api', NOW())",
            ['zztr'.md5($nom), $nom, $description, $rang],
        );

        return (int) $conn->lastInsertId();
    }
}
