<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F21 : ambiance (`mood`) de GET /api/games/recommendation. */
final class CeSoirMoodTest extends ApiTestCase
{
    private const EMAIL = 'cesoir@example.test';

    /** @return array{0: \Symfony\Bundle\FrameworkBundle\KernelBrowser, 1: string, 2: Connection} */
    private function monde(): array
    {
        $client = static::createClient();
        $token = $this->register($client, self::EMAIL);
        $conn = static::getContainer()->get(Connection::class);

        $this->jeu($conn, 'Zzsoir Coop', '["cooperatif"]');
        $this->jeu($conn, 'Zzsoir Fete', '["ambiance","rapide"]');
        $this->jeu($conn, 'Zzsoir Sans', '[]');
        foreach (['Zzsoir Coop', 'Zzsoir Fete', 'Zzsoir Sans'] as $nom) {
            $conn->executeStatement(
                'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE name = ?))',
                [self::EMAIL, $nom],
            );
        }

        return [$client, $token, $conn];
    }

    /** @return string[] */
    private function noms(array $reponse): array
    {
        $noms = array_values(array_filter(
            array_map(static fn ($i) => $i['game']['name'] ?? '', $reponse['items'] ?? []),
            static fn ($n) => str_starts_with($n, 'Zzsoir'),
        ));
        sort($noms);

        return $noms;
    }

    private function reco(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $token, string $query): array
    {
        return $this->noms($this->call($client, 'GET', '/api/games/recommendation?'.$query, token: $token));
    }

    // F21-S02
    public function testEnsembleNeRenvoieQueDesJeuxCooperatifs(): void
    {
        [$client, $token] = $this->monde();

        self::assertSame(['Zzsoir Coop'], $this->reco($client, $token, 'mood=ensemble&scope=library'));
        self::assertSame(['Zzsoir Fete'], $this->reco($client, $token, 'mood=rires&scope=library'));
    }

    // F21-S03
    public function testPeuImporteNAjouteAucunFiltre(): void
    {
        [$client, $token] = $this->monde();

        self::assertSame(
            $this->reco($client, $token, 'scope=library'),
            $this->reco($client, $token, 'mood=peu_importe&scope=library'),
        );
        self::assertCount(3, $this->reco($client, $token, 'mood=peu_importe&scope=library'));
    }

    // F21-S04
    public function testAmbianceInconnueRepond400(): void
    {
        [$client, $token] = $this->monde();

        $this->call($client, 'GET', '/api/games/recommendation?mood=xyz', token: $token);
        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    // F21-S05
    public function testLesReponsesNeModifientPasLesPreferences(): void
    {
        [$client, $token, $conn] = $this->monde();
        $lire = static fn () => $conn->fetchAssociative('SELECT * FROM user_preference WHERE user_id = (SELECT id FROM app_user WHERE email = ?)', [self::EMAIL]);
        $avant = $lire();

        $this->reco($client, $token, 'mood=calme&players=3&maxTime=60&scope=library');

        self::assertSame($avant, $lire());
    }

    // F21-S11
    public function testAnonymeRecoit401(): void
    {
        $client = static::createClient();
        $this->call($client, 'GET', '/api/games/recommendation?mood=calme');
        self::assertSame(401, $client->getResponse()->getStatusCode());
    }

    private function jeu(Connection $conn, string $nom, string $familles): void
    {
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics, year_published, rating_bgg, users_rated, is_expansion, action_verbs, audience_families, created_at)
             VALUES (?, ?, 1, 8, 30, 2, '[]', '[]', 2015, 7.5, 1000, 'f', '[]', ?, NOW())",
            ['zz'.md5($nom), $nom, $familles],
        );
    }
}
