<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F19 : jeux repères. */
final class ReferenceGamesTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function animateur(KernelBrowser $client, string $email = 'anim-rep@example.test'): string
    {
        $token = $this->register($client, $email);
        $this->conn()->executeStatement('UPDATE app_user SET is_animator = TRUE WHERE email = ?', [$email]);

        return $token;
    }

    /** @param list<string> $familles */
    private function jeu(string $nom, bool $extension = false, array $familles = [], ?string $image = null): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, image_url, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[]', ?, '[]', ?, '[]', ?, NOW())",
            ['zr'.md5($nom), $nom, $extension ? 'true' : 'false', json_encode($familles), $image],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }

    /** @return list<int> les identifiants des membres créés */
    private function possesseurs(int $jeu, int $nombre, string $prefixe): array
    {
        $ids = [];
        for ($i = 1; $i <= $nombre; ++$i) {
            $this->conn()->executeStatement("INSERT INTO app_user (email, password_hash, created_at) VALUES (?, 'x', NOW())", ["$prefixe$i@example.test"]);
            $uid = (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', ["$prefixe$i@example.test"]);
            $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$uid, $jeu]);
            $ids[] = $uid;
        }

        return $ids;
    }

    /** @return list<int> */
    private function ids(array $liste): array
    {
        return array_map(static fn (array $j): int => $j['id'], $liste);
    }

    // F19-S01 : un animateur enregistre 12 jeux, un membre les lit dans le même ordre
    public function testAnimateurEnregistreDouzeJeuxEtMembreLitDansLOrdre(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $membre = $this->register($client, 'membre-rep@example.test');
        $ids = [];
        for ($i = 1; $i <= 12; ++$i) {
            $ids[] = $this->jeu("Zzrep Ordre $i", image: "https://cf.geekdo-images.com/zz$i.jpg");
        }
        $ordre = array_reverse($ids);

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => $ordre], $anim);
        self::assertResponseStatusCodeSame(200);
        /** @var list<array<string, mixed>> $lue */
        $lue = $this->call($client, 'GET', '/api/reference-games', token: $membre);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($ordre, $this->ids($lue));
        self::assertSame('Zzrep Ordre 12', $lue[0]['name']);
        self::assertSame('https://cf.geekdo-images.com/zz12.jpg', $lue[0]['image']);
    }

    // F19-S02 : un membre simple reçoit 403, rien n'est écrit
    public function testMembreSimpleRecoit403(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'membre-403-rep@example.test');
        $id = $this->jeu('Zzrep Droits');

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$id]], $membre);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM reference_game'));
    }

    // F19-S03 : liste vide, jeux possédés par au moins 3 membres : un jeu par famille au plus, jamais une extension
    public function testLeRepliRendUnJeuParFamilleSansExtension(): void
    {
        $client = static::createClient();
        $enfants = $this->jeu('Zzrep Enfants', familles: ['enfants']);
        $duoAmbiance = $this->jeu('Zzrep DuoAmbiance', familles: ['duo', 'ambiance']);
        $ambiance = $this->jeu('Zzrep Ambiance', familles: ['ambiance']);
        $extension = $this->jeu('Zzrep Extension', extension: true, familles: ['enfants']);
        foreach ([[$enfants, 3], [$duoAmbiance, 4], [$ambiance, 3], [$extension, 5]] as $k => [$jeu, $n]) {
            $this->possesseurs($jeu, $n, "rep-s03-$k-");
        }
        $membre = $this->register($client, 'lecteur-s03@example.test');

        /** @var list<array<string, mixed>> $lue */
        $lue = $this->call($client, 'GET', '/api/reference-games', token: $membre);

        // enfants -> Enfants ; duo -> DuoAmbiance ; ambiance -> Ambiance (DuoAmbiance déjà pris) : jamais deux fois le même jeu
        self::assertSame([$enfants, $duoAmbiance, $ambiance], $this->ids($lue));
        self::assertNotContains($extension, $this->ids($lue));
    }

    // F19-S04 : moins de 3 membres possesseurs, ou moins de 3 résultats : liste vide
    public function testSousLeSeuilLaListeEstVide(): void
    {
        $client = static::createClient();
        $jeu = $this->jeu('Zzrep Seuil', familles: ['enfants']);
        $this->possesseurs($jeu, 2, 'rep-s04-');
        $membre = $this->register($client, 'lecteur-s04@example.test');

        self::assertSame([], $this->call($client, 'GET', '/api/reference-games', token: $membre));

        // Trois possesseurs mais un seul candidat : moins de 3 résultats, toujours vide.
        $this->possesseurs($jeu, 3, 'rep-s04b-');
        self::assertSame([], $this->call($client, 'GET', '/api/reference-games', token: $membre));
    }

    // F19-S05 : 0 jeu vide la liste ; 24 acceptés ; 25 refusés
    public function testZeroVingtQuatreEtVingtCinq(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $ids = [];
        for ($i = 1; $i <= 25; ++$i) {
            $ids[] = $this->jeu("Zzrep Borne $i");
        }

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => \array_slice($ids, 0, 24)], $anim);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(24, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM reference_game'));

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => $ids], $anim);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(24, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM reference_game'));

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => []], $anim);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM reference_game'));
    }

    // F19-S06 : extension, doublon, identifiant inconnu : 422, état inchangé
    public function testExtensionDoublonEtInconnuRefuses(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $bon = $this->jeu('Zzrep Bon');
        $extension = $this->jeu('Zzrep Ext', extension: true);
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$bon]], $anim);

        foreach ([[$bon, $extension], [$bon, $bon], [$bon, 999999999], 'pas une liste'] as $envoi) {
            $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => $envoi], $anim);
            self::assertResponseStatusCodeSame(422);
            self::assertSame([$bon], array_map('intval', $this->conn()->fetchFirstColumn('SELECT game_id FROM reference_game')));
        }
    }

    // F19-S07 : aucun compte de possesseurs ni identifiant de membre dans la réponse
    public function testLaReponseNeContientQueLesClesPrevues(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $jeu = $this->jeu('Zzrep Donnees', familles: ['duo']);
        $this->possesseurs($jeu, 4, 'rep-s07-');
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$jeu]], $anim);

        /** @var list<array<string, mixed>> $lue */
        $lue = $this->call($client, 'GET', '/api/reference-games', token: $anim);

        self::assertCount(1, $lue);
        self::assertSame(['families', 'id', 'image', 'liked', 'name', 'owned'], $this->cles($lue[0]));
    }

    /** @return list<string> */
    private function cles(array $a): array
    {
        $cles = array_keys($a);
        sort($cles);

        return $cles;
    }

    // F19-S08 : owned et liked reflètent le seul membre connecté
    public function testOwnedEtLikedSontCeuxDuMembreConnecte(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $autre = $this->register($client, 'autre-s08@example.test');
        $moi = $this->register($client, 'moi-s08@example.test');
        $jeu = $this->jeu('Zzrep Etats');
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$jeu]], $anim);
        $uid = (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', ['moi-s08@example.test']);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$uid, $jeu]);
        $this->conn()->executeStatement("INSERT INTO game_feedback (user_id, game_id, verdict) VALUES (?, ?, 'played_liked')", [$uid, $jeu]);

        /** @var list<array<string, mixed>> $miens */
        $miens = $this->call($client, 'GET', '/api/reference-games', token: $moi);
        /** @var list<array<string, mixed>> $siens */
        $siens = $this->call($client, 'GET', '/api/reference-games', token: $autre);

        self::assertTrue($miens[0]['owned']);
        self::assertTrue($miens[0]['liked']);
        self::assertFalse($siens[0]['owned']);
        self::assertFalse($siens[0]['liked']);
    }

    // F19-S09 : un PUT identique rejoué donne le même état
    public function testRejouerLeMemePutDonneLeMemeEtat(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $a = $this->jeu('Zzrep Rejeu A');
        $b = $this->jeu('Zzrep Rejeu B');

        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$b, $a]], $anim);
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$b, $a]], $anim);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [[$b, 1], [$a, 2]],
            array_map(static fn (array $r): array => [(int) $r['game_id'], (int) $r['position']], $this->conn()->fetchAllAssociative('SELECT game_id, position FROM reference_game ORDER BY position')),
        );
    }

    // F19-S10 : la 121e écriture de l'heure est refusée
    public function testLa121eEcritureEstRefusee(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $jeu = $this->jeu('Zzrep Abus');

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$jeu]], $anim);
            self::assertResponseStatusCodeSame(200, "écriture $i");
        }
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$jeu]], $anim);

        self::assertResponseStatusCodeSame(429);
        self::assertNotNull($client->getResponse()->headers->get('Retry-After'));
    }

    // F19-S11 : la suppression du jeu emporte la ligne ; la base refuse deux fois la même position
    public function testCascadeEtPositionUniqueEnBase(): void
    {
        static::createClient();
        $a = $this->jeu('Zzrep Integrite A');
        $b = $this->jeu('Zzrep Integrite B');
        $this->conn()->executeStatement('INSERT INTO reference_game (game_id, position) VALUES (?, 1)', [$a]);

        $this->conn()->executeStatement('DELETE FROM game WHERE id = ?', [$a]);
        self::assertSame(0, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM reference_game WHERE game_id = ?', [$a]));

        $c = $this->jeu('Zzrep Integrite C');
        $this->conn()->executeStatement('INSERT INTO reference_game (game_id, position) VALUES (?, 1)', [$b]);
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/reference_game_position_key/');
        $this->conn()->executeStatement('INSERT INTO reference_game (game_id, position) VALUES (?, 1)', [$c]);
    }

    // F19 : un jeu devenu extension sort de la liste sans erreur
    public function testUnJeuDevenuExtensionSortDeLaListe(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $a = $this->jeu('Zzrep Devenu A');
        $b = $this->jeu('Zzrep Devenu B');
        $this->call($client, 'PUT', '/api/reference-games', ['gameIds' => [$a, $b]], $anim);
        $this->conn()->executeStatement('UPDATE game SET is_expansion = TRUE WHERE id = ?', [$a]);

        /** @var list<array<string, mixed>> $lue */
        $lue = $this->call($client, 'GET', '/api/reference-games', token: $anim);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$b], $this->ids($lue));
    }
}
