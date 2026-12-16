<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\BggApiService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;

/** F07 : origine des jeux possédés (bgg, myludo, manual) et protection des saisies à la main. */
final class UserGameOriginTest extends ApiTestCase
{
    /** F07-S01 */
    public function testUnImportMyLudoPoseLOrigineMyludo(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'origine-myludo@example.test');
        $ids = [$this->jeu('Zzor A'), $this->jeu('Zzor B'), $this->jeu('Zzor C')];

        $this->call($client, 'POST', '/api/myludo/import', ['items' => array_map(static fn (int $id) => ['gameId' => $id], $ids)], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['myludo' => 3], $this->origines('origine-myludo@example.test'));
    }

    /** F07-S02 */
    public function testUnImportBggPoseLOrigineBgg(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $token = $this->register($client, 'origine-bgg@example.test');
        $a = $this->jeu('Zzor BGG A');
        $b = $this->jeu('Zzor BGG B');
        $bggA = (string) $this->bggId($a);
        $bggB = (string) $this->bggId($b);

        $bgg = $this->createStub(BggApiService::class);
        $bgg->method('fetchCollection')->willReturn([
            ['bggId' => $bggA, 'userRating' => 8.0, 'isExpansion' => false],
            ['bggId' => $bggB, 'userRating' => null, 'isExpansion' => false],
        ]);
        static::getContainer()->set(BggApiService::class, $bgg);

        $this->call($client, 'POST', '/api/bgg/import', ['username' => 'Kiki'], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['bgg' => 2], $this->origines('origine-bgg@example.test'));
    }

    /** F07-S03 */
    public function testUnReimportNeRequalifiePasUneSaisieAlaMain(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'origine-rejeu@example.test');
        $jeu = $this->jeu('Zzor Rejeu');
        $this->posseder('origine-rejeu@example.test', $jeu, 'manual');

        $this->call($client, 'POST', '/api/myludo/import', ['items' => [['gameId' => $jeu, 'rating' => 7]]], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['manual' => 1], $this->origines('origine-rejeu@example.test'));
    }

    /** F07-S04 */
    public function testLeDetachementAvecViderLaLudothequeGardeLesSaisies(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'origine-vide@example.test');
        $a = $this->jeu('Zzor Vide A');
        $b = $this->jeu('Zzor Vide B');
        $c = $this->jeu('Zzor Vide C');
        $this->posseder('origine-vide@example.test', $a, 'bgg');
        $this->posseder('origine-vide@example.test', $b, 'myludo');
        $this->posseder('origine-vide@example.test', $c, 'manual');

        $res = $this->call($client, 'DELETE', '/api/bgg/link', ['clearLibrary' => true], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(2, $res['removed']);
        self::assertSame(1, $res['kept']);
        self::assertSame(['manual' => 1], $this->origines('origine-vide@example.test'));
    }

    /** F07-S05 */
    public function testLaBaseRefuseUneOrigineInconnue(): void
    {
        $client = static::createClient();
        $this->register($client, 'origine-check@example.test');
        $jeu = $this->jeu('Zzor Check');
        $db = static::getContainer()->get(Connection::class);

        $db->beginTransaction();
        try {
            $this->posseder('origine-check@example.test', $jeu, 'inconnue');
            self::fail('La contrainte CHECK aurait dû refuser l\'origine.');
        } catch (DriverException) {
            self::addToAssertionCount(1);
        } finally {
            $db->rollBack();
        }
        self::assertSame([], $this->origines('origine-check@example.test'));
    }

    /** F07-S06 */
    public function testLaColonneEstNonNulleAvecBggPourDefaut(): void
    {
        $client = static::createClient();
        $this->register($client, 'origine-defaut@example.test');
        $jeu = $this->jeu('Zzor Defaut');
        $db = static::getContainer()->get(Connection::class);

        $db->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), ?)', ['origine-defaut@example.test', $jeu]);

        self::assertSame(['bgg' => 1], $this->origines('origine-defaut@example.test'));
        self::assertSame('NO', $db->fetchOne("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'user_game' AND column_name = 'origin'"));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM user_game WHERE origin IS NULL'));
    }

    /** F07-S07 */
    public function testLeDetachementNeTouchePasLaLudothequeDUnAutreMembre(): void
    {
        $client = static::createClient();
        $tokenA = $this->register($client, 'origine-a@example.test');
        $this->register($client, 'origine-b@example.test');
        $jeu = $this->jeu('Zzor Droits');
        $this->posseder('origine-a@example.test', $jeu, 'bgg');
        $this->posseder('origine-b@example.test', $jeu, 'bgg');

        $this->call($client, 'DELETE', '/api/bgg/link', ['clearLibrary' => true], $tokenA);

        self::assertSame([], $this->origines('origine-a@example.test'));
        self::assertSame(['bgg' => 1], $this->origines('origine-b@example.test'));
    }

    /** F07-S08 : `/api/library` expose `origins`, le catalogue public n'expose rien de nouveau. */
    public function testLaLudothequeExposeLesOriginesEtLeCatalogueNon(): void
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ACCEPT', 'application/json');
        $token = $this->register($client, 'origine-lecture@example.test');
        $jeu = $this->jeu('Zzor Lecture');
        $this->posseder('origine-lecture@example.test', $jeu, 'manual');

        $biblio = $this->call($client, 'GET', '/api/library', null, $token);
        self::assertResponseIsSuccessful();
        self::assertSame([(string) $jeu => 'manual'], $biblio['origins']);

        $fiche = $this->call($client, 'GET', '/api/catalogue/games/'.$this->bggId($jeu));
        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('origin', $fiche);
        self::assertArrayNotHasKey('origins', $fiche);

        $recherche = $this->call($client, 'GET', '/api/games/search?q=Zzor+Lecture', null, $token);
        self::assertStringNotContainsString('origin', json_encode($recherche, \JSON_THROW_ON_ERROR));
    }

    private function jeu(string $nom): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, created_at) VALUES (?, ?, '[]', '[]', '[]', NOW())",
            ['zzor'.md5($nom), $nom],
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
}
