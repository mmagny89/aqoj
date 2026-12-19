<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

final class GameSummaryTest extends ApiTestCase
{
    // F14-S05 : le membre a aimé un voisin, la phrase le cite
    public function testLaPhraseFinaleCiteLeJeuAimeProche(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'resume-aime@example.test');
        $aime = $this->jeu('Zzres Aime', ['tuiles', 'ressources'], 3000);
        $this->jeu('Zzres Connu', ['tuiles', 'ressources'], 5);
        $courant = $this->jeu('Zzres Courant', ['tuiles', 'ressources'], 4000);
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 9)',
            ['resume-aime@example.test', $aime],
        );

        $fiche = $this->call($client, 'GET', '/api/games/'.$courant, token: $token);

        self::assertSame(['id' => $aime, 'name' => 'Zzres Aime'], $fiche['summary']['similarTo']);
        self::assertStringEndsWith('Ça plaira si vous avez aimé Zzres Aime.', $fiche['summary']['text']);
    }

    // Behind : un jeu aimé sans verbe en commun, seulement proche par les chiffres, n'est pas cité
    public function testUnJeuAimeSansRienEnCommunNEstPasCite(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'resume-chiffres@example.test');
        $aime = $this->jeu('Zzres Etranger', ['moteur'], 3000, mecanique: 'Auction');
        $courant = $this->jeu('Zzres Voisin', ['bluff'], 4000);
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 9)',
            ['resume-chiffres@example.test', $aime],
        );

        $fiche = $this->call($client, 'GET', '/api/games/'.$courant, token: $token);

        self::assertStringNotContainsString('Zzres Etranger', $fiche['summary']['text'] ?? '');
    }

    // F14-S06 : sans jeu aimé, le voisin le mieux classé ; sans voisin, phrase omise
    public function testRepliSurLeVoisinConnuPuisPhraseOmise(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'resume-repli@example.test');
        $this->jeu('Zzres Obscur', ['equipe', 'chance'], 9000);
        $this->jeu('Zzres Vedette', ['equipe', 'chance'], 12);
        $courant = $this->jeu('Zzres Courant', ['equipe', 'chance'], 4000);
        $seul = $this->jeu('Zzres Seul', ['adresse'], null, mecanique: 'Zzres Mécanique à part');

        $fiche = $this->call($client, 'GET', '/api/games/'.$courant, token: $token);
        self::assertSame('Zzres Vedette', $fiche['summary']['similarTo']['name']);
        self::assertStringEndsWith('Ça plaira si vous avez aimé Zzres Vedette.', $fiche['summary']['text']);

        $fiche = $this->call($client, 'GET', '/api/games/'.$seul, token: $token);
        self::assertNull($fiche['summary']['similarTo']);
        self::assertStringNotContainsString('Ça plaira', $fiche['summary']['text']);
    }

    // F14-S07 : deux membres voient le même résumé hors phrase finale
    public function testDeuxMembresVoientLeMemeResumeHorsPhraseFinale(): void
    {
        $client = static::createClient();
        $a = $this->register($client, 'resume-a@example.test');
        $b = $this->register($client, 'resume-b@example.test');
        $aime = $this->jeu('Zzres Aime A', ['paquet', 'cartes'], null);
        $courant = $this->jeu('Zzres Courant', ['paquet', 'cartes'], 4000);
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 9)',
            ['resume-a@example.test', $aime],
        );

        $pourA = $this->call($client, 'GET', '/api/games/'.$courant, token: $a)['summary']['text'];
        $pourB = $this->call($client, 'GET', '/api/games/'.$courant, token: $b)['summary']['text'];

        $sans = static fn (string $t): string => preg_replace('/ Ça plaira si vous avez aimé .*$/u', '', $t);
        self::assertNotSame($pourA, $pourB);
        self::assertSame($sans($pourA), $sans($pourB));
    }

    // F14-S08 : la requête n'appelle pas BGG ; F14-S04 : sans donnée, pas de résumé
    public function testAucunAppelBggEtAucunResumeSansDonnee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'resume-net@example.test');
        $courant = $this->jeu('Zzres Courant', ['tuiles'], 4000);
        $vide = $this->jeu('Zzres Vide', [], null, vide: true);

        $bgg = static::getContainer()->get('test.bgg_http_client');
        $avant = $bgg->getRequestsCount();
        $fiche = $this->call($client, 'GET', '/api/games/'.$courant, token: $token);
        self::assertResponseIsSuccessful();
        self::assertNotNull($fiche['summary']);
        self::assertSame($avant, $bgg->getRequestsCount());

        self::assertNull($this->call($client, 'GET', '/api/games/'.$vide, token: $token)['summary']);
    }

    // Régression : une fiche sans verbe d'action mais avec des mécaniques répondait 500 (ORDER BY 0)
    public function testUneFicheSansVerbeRepondEtSansVoisin(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'resume-sansverbe@example.test');
        $sansVerbe = $this->jeu('Zzres Sans Verbe', [], null);

        $fiche = $this->call($client, 'GET', '/api/games/'.$sansVerbe, token: $token);

        self::assertResponseIsSuccessful();
        // Ni famille ni geste : la fiche n'a pas de résumé (joueurs, durée et niveau sont dans les faits clés).
        self::assertNull($fiche['summary']);
    }

    private function jeu(string $nom, array $verbes, ?int $rang, bool $vide = false, string $mecanique = 'Dice Rolling'): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, rating_bgg, users_rated, bgg_rank, is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, ?, ?, ?, ?, '[]', ?, 2020, 7.5, 500, ?, false, ?, '[]', '[]', NOW())",
            ['zr'.md5($nom), $nom, $vide ? 0 : 2, $vide ? 0 : 4, $vide ? 0 : 45, $vide ? 0 : 2.0, json_encode([$mecanique]), $rang, json_encode($verbes)],
        );

        return (int) $conn->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }
}
