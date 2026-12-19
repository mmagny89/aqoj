<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F24 : choisir un membre de la plateforme comme invité (nom affiché, refus d'être proposé). */
final class GroupMemberTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function uid(string $email): int
    {
        return (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
    }

    public function testListeSansSoiMemeSansRefusNiSansNomEtSansEmail(): void
    {
        $client = static::createClient();
        $moi = $this->register($client, 'gm-moi@example.test');
        $ok = $this->register($client, 'gm-ok@example.test');
        $refus = $this->register($client, 'gm-refus@example.test');
        $this->register($client, 'gm-sans-nom@example.test');
        // Un compte ancien peut ne pas avoir de nom : il n'est pas proposable.
        $this->conn()->executeStatement('UPDATE app_user SET display_name = NULL WHERE email = ?', ['gm-sans-nom@example.test']);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Camille'], $ok);
        self::assertResponseStatusCodeSame(200);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Refus'], $refus);
        $this->call($client, 'PUT', '/api/user/group-profile', ['refused' => true], $refus);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Moi'], $moi);

        $liste = $this->call($client, 'GET', '/api/group/members', null, $moi);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([['id' => $this->uid('gm-ok@example.test'), 'name' => 'Camille']], $liste['items']);
        self::assertStringNotContainsString('@', json_encode($liste, \JSON_THROW_ON_ERROR));

        self::assertSame([], $this->call($client, 'GET', '/api/group/members?q=zzz', null, $moi)['items']);
        self::assertCount(1, $this->call($client, 'GET', '/api/group/members?q=cam', null, $moi)['items']);
    }

    public function testReglageValideEtAnonyme(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'gm-reglage@example.test');

        foreach ([['displayName' => 'a@b.fr'], ['displayName' => 'x'], ['displayName' => ''], ['displayName' => 5]] as $mauvais) {
            $this->call($client, 'PUT', '/api/user/display-name', $mauvais, $token);
            self::assertResponseStatusCodeSame(422);
        }
        $this->call($client, 'PUT', '/api/user/group-profile', ['refused' => 'oui'], $token);
        self::assertResponseStatusCodeSame(422);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => '  Léa  '], $token);
        self::assertSame(['displayName' => 'Léa', 'refused' => false], $this->call($client, 'GET', '/api/user/group-profile', null, $token));

        $this->call($client, 'GET', '/api/group/members');
        self::assertResponseStatusCodeSame(401);
    }

    public function testInviteMembreDansLaRecommandation(): void
    {
        $client = static::createClient();
        $moi = $this->register($client, 'gm-r-moi@example.test');
        $autre = $this->register($client, 'gm-r-autre@example.test');
        $cache = $this->register($client, 'gm-r-cache@example.test');
        $this->call($client, 'PUT', '/api/user/group-profile', ['displayName' => 'Autre'], $autre);
        $this->call($client, 'PUT', '/api/user/group-profile', ['displayName' => 'Caché', 'refused' => true], $cache);
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']], $autre);
        $idAutre = $this->uid('gm-r-autre@example.test');

        $duo = $this->insererJeu(987659001, 'duo', 5.0);
        $strat = $this->insererJeu(987659002, 'strategie', 9.0);

        $reponse = $this->call($client, 'POST', '/api/games/group-recommendation', ['guests' => [['memberId' => $idAutre]]], $moi);

        self::assertResponseStatusCodeSame(200);
        $ids = array_values(array_filter(array_map(static fn (array $i): int => $i['game']['id'], $reponse['items']), static fn (int $id): bool => $id > 987658000));
        self::assertSame([$duo, $strat], $ids);
        self::assertSame(2, $reponse['players']);
        self::assertStringNotContainsString('Autre', json_encode($reponse, \JSON_THROW_ON_ERROR));

        // Refusé, soi-même, inconnu, doublon, et mélange membre + jeux dans un même invité : 422.
        foreach ([
            [['memberId' => $this->uid('gm-r-cache@example.test')]],
            [['memberId' => $this->uid('gm-r-moi@example.test')]],
            [['memberId' => 999999999]],
            [['memberId' => $idAutre], ['memberId' => $idAutre]],
            [['memberId' => $idAutre, 'gameIds' => [$duo]]],
        ] as $guests) {
            $this->call($client, 'POST', '/api/games/group-recommendation', ['guests' => $guests], $moi);
            self::assertResponseStatusCodeSame(422);
        }
    }

    private function insererJeu(int $id, string $famille, float $note): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (id, bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, rating_bgg, created_at)
             VALUES (?, ?, ?, 1, 10, 45, 2.0, '[]', '[]', false, '[]', ?, '[]', ?, NOW())",
            [$id, 'zm'.$id, "Zzmembre $id", json_encode([$famille]), $note],
        );
        $this->conn()->executeStatement('INSERT INTO association_game (game_id) VALUES (?)', [$id]);

        return $id;
    }
}
