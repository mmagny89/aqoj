<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** F32 : « Partager mes envies » (`GET`, `PUT` et `DELETE /api/user/wish-sharing`). */
final class WishSharingTest extends ApiTestCase
{
    /** F32-S01 */
    public function testActiverPuisLireRendLeNom(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s01@example.test');
        $avant = $this->call($client, 'GET', '/api/user/wish-sharing', null, $token);
        self::assertFalse($avant['enabled']);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => '  Alice   D. '], $token);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);
        self::assertResponseStatusCodeSame(200);

        self::assertSame(['enabled' => true, 'displayName' => 'Alice D.'], $this->call($client, 'GET', '/api/user/wish-sharing', null, $token));
    }

    /** F32-S02 : désactiver ne supprime aucune envie ; le nom reste pré-rempli. */
    public function testDesactiverGardeLesEnvies(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s02@example.test');
        $jeu = $this->jeu('Zzwish S02');
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game_feedback (user_id, game_id, verdict) VALUES ((SELECT id FROM app_user WHERE email = 'wish-s02@example.test'), ?, 'want_to_play')",
            [$jeu],
        );
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $token);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);

        $this->call($client, 'DELETE', '/api/user/wish-sharing', null, $token);

        self::assertResponseStatusCodeSame(204);
        self::assertFalse($this->call($client, 'GET', '/api/user/wish-sharing', null, $token)['enabled']);
        self::assertSame(1, (int) $conn->fetchOne("SELECT COUNT(*) FROM game_feedback WHERE game_id = ? AND verdict = 'want_to_play'", [$jeu]));
        self::assertSame(0, $this->lignes('wish-s02@example.test'));
    }

    /** F32-S03 */
    public function testLesNomsInvalidesSontRefuses(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s03@example.test');

        $refuses = ['vide' => '', 'un caractère' => 'A', '31 caractères' => str_repeat('a', 31), 'e-mail' => 'moi@example.com', 'lien' => 'https://exemple.fr', 'octet NUL' => "Al\u{0}ice", 'absent' => null];
        foreach ($refuses as $cas => $nom) {
            $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => $nom], $token);
            self::assertResponseStatusCodeSame(422, $cas);
        }
        self::assertSame(0, $this->lignes('wish-s03@example.test'));
        self::assertFalse($this->call($client, 'GET', '/api/user/wish-sharing', null, $token)['enabled']);
    }

    /** F32-S04 */
    public function testLeRejeuDuPutNeDoublePasEtMetLeNomAJour(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s04@example.test');

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $token);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice B.'], $token);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);

        self::assertSame(1, $this->lignes('wish-s04@example.test'));
        self::assertSame('Alice B.', $this->call($client, 'GET', '/api/user/wish-sharing', null, $token)['displayName']);
    }

    /** F32-S05 : doublon refusé en SQL, suppression du compte en cascade. */
    public function testLaCleRefuseLeDoublonEtLaSuppressionDuCompteCascade(): void
    {
        $client = static::createClient();
        $this->register($client, 'wish-s05@example.test');
        $conn = static::getContainer()->get(Connection::class);
        $sql = "INSERT INTO wish_sharing (user_id, display_name) VALUES ((SELECT id FROM app_user WHERE email = 'wish-s05@example.test'), 'Sam')";
        $conn->executeStatement($sql);

        $conn->executeStatement('SAVEPOINT doublon');
        try {
            $conn->executeStatement($sql);
            self::fail('Le doublon user_id aurait dû être refusé.');
        } catch (UniqueConstraintViolationException) {
            $conn->executeStatement('ROLLBACK TO SAVEPOINT doublon');
        }
        self::assertSame(1, $this->lignes('wish-s05@example.test'));

        $conn->executeStatement("DELETE FROM app_user WHERE email = 'wish-s05@example.test'");
        self::assertSame(0, (int) $conn->fetchOne("SELECT COUNT(*) FROM wish_sharing WHERE display_name = 'Sam'"));
    }

    /** F32-S06 */
    public function testLe121eAppelDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s06@example.test');

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 0 === $i % 2 ? 'DELETE' : 'PUT', '/api/user/wish-sharing', ['displayName' => 'Dana'], $token);
            self::assertLessThan(300, $client->getResponse()->getStatusCode(), "appel $i");
        }
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Dana'], $token);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);

        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($client->getResponse()->headers->get('Retry-After'));
    }

    /** F32-S07 */
    public function testUnAnonymeRecoitUn401(): void
    {
        $client = static::createClient();
        foreach (['GET', 'PUT', 'DELETE'] as $methode) {
            $this->call($client, $methode, '/api/user/wish-sharing', ['displayName' => 'Alice']);
            self::assertResponseStatusCodeSame(401, $methode);
        }
    }

    /** F32-S08 : ni e-mail ni identifiant dans les réponses ; nom pré-rempli depuis F18. */
    public function testLesReponsesNeContiennentNiEmailNiIdentifiant(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'wish-s08@example.test');
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Pat'], $token);

        $lue = $this->call($client, 'GET', '/api/user/wish-sharing', null, $token);
        self::assertSame(['enabled' => false, 'displayName' => 'Pat'], $lue);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $token);
        $corps = $client->getResponse()->getContent();

        self::assertStringNotContainsString('wish-s08', $corps);
        self::assertSame(['enabled', 'displayName'], array_keys(json_decode($corps, true)));
    }

    private function jeu(string $nom): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, created_at) VALUES (?, ?, '[]', '[]', '[]', '[]', NOW())",
            ['zzwish'.md5($nom), $nom],
        );

        return (int) $conn->lastInsertId();
    }

    private function lignes(string $email): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne(
            'SELECT COUNT(*) FROM wish_sharing WHERE user_id = (SELECT id FROM app_user WHERE email = ?)',
            [$email],
        );
    }
}
