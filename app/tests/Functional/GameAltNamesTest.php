<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** Noms alternatifs BGG : retrouvés par la recherche, rendus par la fiche, absents des cartes. */
final class GameAltNamesTest extends ApiTestCase
{
    public function testUnJeuSeRetrouveParUnDeSesNomsAlternatifs(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'alt-s01@example.test');
        $dito = $this->creerJeu('Zzalt Dito', ['Zzalt Jinxo']);
        $autre = $this->creerJeu('Zzalt Autre', []);

        $rep = $this->call($client, 'GET', '/api/games/search?q=zzalt+jinxo&local=1', null, $token);
        self::assertResponseIsSuccessful();
        $ids = array_column($rep['games'] ?? $rep['items'] ?? $rep, 'id');
        self::assertContains($dito, $ids);
        self::assertNotContains($autre, $ids);
        self::assertArrayNotHasKey('altNames', ($rep['games'] ?? $rep['items'] ?? $rep)[0], 'jamais dans une carte');
    }

    public function testLaFicheRendLesNomsAlternatifs(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'alt-s02@example.test');
        $dito = $this->creerJeu('Zzalt Dito 2', ['Zzalt Jinxo 2']);

        $rep = $this->call($client, 'GET', "/api/games/$dito", null, $token);
        self::assertSame(['Zzalt Jinxo 2'], $rep['altNames']);
    }

    /** @param list<string> $alts */
    private function creerJeu(string $nom, array $alts): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, alt_names, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, false, '[]', ?, NOW())",
            ['zzalt'.md5($nom), $nom, json_encode($alts)],
        );

        return (int) $conn->lastInsertId();
    }
}
