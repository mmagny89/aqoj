<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F09 : `GET /api/library/suggestions`, la grille « Construire ma ludothèque ». */
final class LibrarySuggestionsTest extends ApiTestCase
{
    /** F09-S01 */
    public function testLaGrilleRend60JeuxEtCeuxDeLAssociationPassentEnPremierSelonLeNombreDeMembres(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'sugg-s01@example.test');
        $membres = $this->membres('sugg-s01', 5);

        $petit = $this->jeu('Zzsg S01 asso petit');
        $grand = $this->jeu('Zzsg S01 asso grand');
        $autre = $this->jeu('Zzsg S01 membres');
        foreach (range(1, 64) as $i) {
            $this->jeu(\sprintf('Zzsg S01 neutre %02d', $i));
        }
        $this->association($petit, 'sugg-s01-1@example.test');
        $this->association($grand, 'sugg-s01-1@example.test');
        foreach (\array_slice($membres, 0, 3) as $m) {
            $this->posseder($m, $petit);
        }
        foreach ($membres as $m) {
            $this->posseder($m, $grand);
        }
        foreach (\array_slice($membres, 0, 4) as $m) {
            $this->posseder($m, $autre);
        }

        $reponse = $this->call($client, 'GET', '/api/library/suggestions', null, $token);

        self::assertResponseIsSuccessful();
        self::assertCount(60, $reponse['items']);
        self::assertTrue($reponse['hasMore']);
        self::assertSame([$grand, $petit, $autre], \array_slice(array_column($reponse['items'], 'id'), 0, 3));
        self::assertSame([5, 3, 4], \array_slice(array_column($reponse['items'], 'owners'), 0, 3));
        self::assertTrue($reponse['items'][0]['inAssociation']);
        self::assertFalse($reponse['items'][2]['inAssociation']);
    }

    /** F09-S02 */
    public function testUnJeuPossedeParDeuxMembresNEstPasClasseSurCeCompte(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'sugg-s02@example.test');
        $membres = $this->membres('sugg-s02', 2);
        $rare = $this->jeu('Zzsg S02 rare');
        $this->jeu('Zzsg S02 autre');
        $assoc = $this->jeu('Zzsg S02 asso');
        $this->association($assoc, 'sugg-s02-1@example.test');
        foreach ($membres as $m) {
            $this->posseder($m, $rare);
            $this->posseder($m, $assoc);
        }

        $reponse = $this->call($client, 'GET', '/api/library/suggestions', null, $token);

        $parId = array_column($reponse['items'], null, 'id');
        self::assertNull($parId[$rare]['owners']);
        // Un jeu de l'association est proposé même sous le seuil, en tête, sans compte exposé.
        self::assertSame($assoc, $reponse['items'][0]['id']);
        self::assertNull($reponse['items'][0]['owners']);
    }

    /** F09-S03 */
    public function testQuandToutEstDejaPossedeLaGrilleEstVide(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sugg-s03@example.test');
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            'INSERT INTO user_game (user_id, game_id, origin) SELECT (SELECT id FROM app_user WHERE email = ?), id, ? FROM game WHERE is_expansion = false',
            ['sugg-s03@example.test', 'manual'],
        );

        $reponse = $this->call($client, 'GET', '/api/library/suggestions', null, $token);

        self::assertResponseIsSuccessful();
        self::assertSame([], $reponse['items']);
        self::assertFalse($reponse['hasMore']);
    }

    /** F09-S04 */
    public function testUnJeuPossedeParLAppelantEstAbsent(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sugg-s04@example.test');
        $mien = $this->jeu('Zzsg S04 mien');
        $autre = $this->jeu('Zzsg S04 autre');
        $this->posseder('sugg-s04@example.test', $mien);

        $ids = array_column($this->call($client, 'GET', '/api/library/suggestions', null, $token)['items'], 'id');

        self::assertNotContains($mien, $ids);
        self::assertContains($autre, $ids);
    }

    /** F09-S05 */
    public function testUneExtensionNEstJamaisProposee(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'sugg-s05@example.test');
        $membres = $this->membres('sugg-s05', 4);
        $extension = $this->jeu('Zzsg S05 extension', true);
        $this->association($extension, 'sugg-s05-1@example.test');
        foreach ($membres as $m) {
            $this->posseder($m, $extension);
        }

        $ids = array_column($this->call($client, 'GET', '/api/library/suggestions', null, $token)['items'], 'id');

        self::assertNotContains($extension, $ids);
    }

    /** F09-S06 */
    public function testAnonymeRecoit401(): void
    {
        $client = static::createClient();

        $this->call($client, 'GET', '/api/library/suggestions');

        self::assertResponseStatusCodeSame(401);
    }

    /** F09-S06, F09-S07 : aucun nom ni identifiant de membre dans la réponse */
    public function testLaReponseNeContientNiNomNiIdentifiantDeMembre(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'sugg-s07@example.test');
        $membres = $this->membres('sugg-s07', 4);
        $jeu = $this->jeu('Zzsg S07 jeu');
        $this->association($jeu, 'sugg-s07-1@example.test');
        foreach ($membres as $m) {
            $this->posseder($m, $jeu);
        }

        $client->request('GET', '/api/library/suggestions', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $brut = (string) $client->getResponse()->getContent();
        $reponse = json_decode($brut, true, flags: \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('sugg-s07-', $brut);
        foreach (['userId', 'user_id', 'owner', 'members', 'addedBy', 'added_by', 'email'] as $cle) {
            self::assertStringNotContainsString('"'.$cle.'"', $brut);
        }
        self::assertSame(['items', 'page', 'hasMore', 'ownedCount'], array_keys($reponse));
        // Les champs d'un item sont ceux d'une fiche de jeu, plus `owned`, `inAssociation`, `owners`.
        $cles = array_keys($reponse['items'][0]);
        self::assertContains('owners', $cles);
        self::assertContains('inAssociation', $cles);
        self::assertIsInt($reponse['items'][0]['owners']);
    }

    /** F09-S08 */
    public function testUnePageAuDelaDeLaDerniereEstVide(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sugg-s08@example.test');
        $this->jeu('Zzsg S08 jeu');

        $reponse = $this->call($client, 'GET', '/api/library/suggestions?page=9999', null, $token);

        self::assertResponseIsSuccessful();
        self::assertSame([], $reponse['items']);
        self::assertFalse($reponse['hasMore']);
    }

    /** F09-S10 : le compteur vient de l'API (jeux possédés de l'appelant) */
    public function testOwnedCountEstLeNombreDeJeuxDeLAppelant(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sugg-cpt@example.test');
        $a = $this->jeu('Zzsg CPT a');
        $this->jeu('Zzsg CPT b');
        $this->posseder('sugg-cpt@example.test', $a);

        $reponse = $this->call($client, 'GET', '/api/library/suggestions', null, $token);

        self::assertSame(1, $reponse['ownedCount']);
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, is_expansion, created_at) VALUES (?, ?, '[]', '[]', '[]', '[]', ?, NOW())",
            ['zzsg'.md5($nom), $nom, $extension ? 'true' : 'false'],
        );

        return (int) $conn->lastInsertId();
    }

    /** @return list<string> adresses des membres créés (sugg-xxx-1@… à -n@…) */
    private function membres(string $prefixe, int $n): array
    {
        $conn = static::getContainer()->get(Connection::class);
        $emails = [];
        foreach (range(1, $n) as $i) {
            $email = \sprintf('%s-%d@example.test', $prefixe, $i);
            $conn->executeStatement("INSERT INTO app_user (email, password_hash, created_at) VALUES (?, 'x', NOW())", [$email]);
            $emails[] = $email;
        }

        return $emails;
    }

    private function posseder(string $email, int $jeu): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO user_game (user_id, game_id, origin) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 'manual')",
            [$email, $jeu],
        );
    }

    private function association(int $jeu, string $ajoutePar): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO association_game (game_id, added_by) VALUES (?, (SELECT id FROM app_user WHERE email = ?))',
            [$jeu, $ajoutePar],
        );
    }
}
