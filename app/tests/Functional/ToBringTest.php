<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F33 : « À emmener » (`GET /api/user/to-bring`). */
final class ToBringTest extends ApiTestCase
{
    protected function tearDown(): void
    {
        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'libre';
        parent::tearDown();
    }

    /**
     * @return list<array{game: array<string, mixed>, wishers: array{names: list<string>, others: int}}>
     */
    private function liste(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $token): array
    {
        /** @var list<array{game: array<string, mixed>, wishers: array{names: list<string>, others: int}}> $liste */
        $liste = $this->call($client, 'GET', '/api/user/to-bring', null, $token);

        return $liste;
    }

    /** F33-S01 */
    public function testLeJeuDeMaLudothequeSouhaiteParUnMembreQuiPartageApparaitAvecSonNom(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s01-b@example.test');
        $this->register($client, 'tb-s01-a@example.test');
        $x = $this->jeu('Zztb S01');
        $this->posseder('tb-s01-b@example.test', $x);
        $this->souhaite('tb-s01-a@example.test', $x, 'Alice');

        $liste = $this->liste($client, $b);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $liste);
        self::assertSame($x, $liste[0]['game']['id']);
        self::assertSame(['names' => ['Alice'], 'others' => 0], $liste[0]['wishers']);
    }

    /** F33-S02 */
    public function testUnJeuNonPossedeEstAbsent(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s02-b@example.test');
        $this->register($client, 'tb-s02-a@example.test');
        $x = $this->jeu('Zztb S02');
        $this->souhaite('tb-s02-a@example.test', $x, 'Alice');

        self::assertSame([], $this->liste($client, $b));
    }

    /** F33-S03 */
    public function testUnMembreQuiNePartagePasNApparaitPas(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s03-b@example.test');
        $this->register($client, 'tb-s03-a@example.test');
        $x = $this->jeu('Zztb S03');
        $this->posseder('tb-s03-b@example.test', $x);
        $this->souhaite('tb-s03-a@example.test', $x, null);

        self::assertSame([], $this->liste($client, $b));
    }

    /** F33-S04 : partage coupé, envie retirée ou partie enregistrée : le jeu disparaît ; jeu retiré de ma ludothèque aussi. */
    public function testLeJeuDisparaitQuandLePartageOuLEnvieSArrete(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s04-b@example.test');
        $a = $this->register($client, 'tb-s04-a@example.test');
        $conn = static::getContainer()->get(Connection::class);
        $x = $this->jeu('Zztb S04');
        $this->posseder('tb-s04-b@example.test', $x);

        $this->souhaite('tb-s04-a@example.test', $x, 'Alice');
        $this->call($client, 'DELETE', '/api/user/wish-sharing', null, $a);
        self::assertSame([], $this->liste($client, $b), 'partage coupé');

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $a);
        $this->call($client, 'PUT', '/api/user/wish-sharing', null, $a);
        self::assertCount(1, $this->liste($client, $b), 'partage rétabli');
        $this->call($client, 'DELETE', "/api/games/$x/feedback", null, $a);
        self::assertSame([], $this->liste($client, $b), 'envie retirée');

        $this->call($client, 'PUT', "/api/games/$x/feedback", ['verdict' => 'want_to_play'], $a);
        self::assertCount(1, $this->liste($client, $b));
        $conn->executeStatement(
            "INSERT INTO game_session (user_id, game_id, players_count, played_at, import_key) VALUES ((SELECT id FROM app_user WHERE email = 'tb-s04-a@example.test'), ?, 3, NOW(), 'zztb-s04')",
            [$x],
        );
        self::assertSame([], $this->liste($client, $b), 'partie enregistrée');

        $conn->executeStatement('DELETE FROM game_session WHERE import_key = ?', ['zztb-s04']);
        $this->souhaite('tb-s04-a@example.test', $x, 'Alice');
        self::assertCount(1, $this->liste($client, $b));
        $conn->executeStatement('DELETE FROM user_game WHERE game_id = ?', [$x]);
        self::assertSame([], $this->liste($client, $b), 'jeu retiré de ma ludothèque');
    }

    /** F33-S05 */
    public function testUnCompteExpireEnModeAdhesionNApparaitPlus(): void
    {
        $client = static::createClient();
        $this->register($client, 'tb-s05-exp@example.test');
        $this->register($client, 'tb-s05-vue@example.test');
        $x = $this->jeu('Zztb S05');
        $this->posseder('tb-s05-vue@example.test', $x);
        $this->souhaite('tb-s05-exp@example.test', $x, 'Expiré');
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement("UPDATE app_user SET membership_number = 'EDJ-0001', membership_expired = TRUE WHERE email = 'tb-s05-exp@example.test'");
        $conn->executeStatement("UPDATE app_user SET membership_exempt = TRUE WHERE email = 'tb-s05-vue@example.test'");
        $vue = $this->call($client, 'POST', '/api/auth/login', ['email' => 'tb-s05-vue@example.test', 'password' => 'mot-de-passe-solide'])['token'];

        self::assertCount(1, $this->liste($client, $vue), 'hors adhésion');

        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'adhesion';
        self::assertSame([], $this->liste($client, $vue));
    }

    /** F33-S06 */
    public function testMesPropresEnviesNApparaissentPas(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s06@example.test');
        $x = $this->jeu('Zztb S06');
        $this->posseder('tb-s06@example.test', $x);
        $this->souhaite('tb-s06@example.test', $x, 'Moi');

        self::assertSame([], $this->liste($client, $b));
    }

    /** F33-S07 : 25 souhaiteurs = 20 noms puis 5 autres ; aucun souhaiteur = liste vide. */
    public function testVingtNomsAuPlusPuisLeNombreDesAutres(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s07-b@example.test');
        $x = $this->jeu('Zztb S07');
        $this->posseder('tb-s07-b@example.test', $x);
        self::assertSame([], $this->liste($client, $b));

        for ($i = 1; $i <= 25; ++$i) {
            $email = \sprintf('tb-s07-%02d@example.test', $i);
            // Limiteur d'inscription : 5 par heure et par adresse.
            static::getContainer()->get('cache.rate_limiter')->clear();
            $this->register($client, $email);
            $this->souhaite($email, $x, \sprintf('Membre %02d', $i));
        }
        $liste = $this->liste($client, $b);

        self::assertCount(20, $liste[0]['wishers']['names']);
        self::assertSame(5, $liste[0]['wishers']['others']);
        self::assertSame('Membre 01', $liste[0]['wishers']['names'][0]);
    }

    /** F33-S08 */
    public function testUnAnonymeRecoitUn401(): void
    {
        $client = static::createClient();
        $this->call($client, 'GET', '/api/user/to-bring');

        self::assertResponseStatusCodeSame(401);
    }

    /** F33-S09 : ni e-mail ni identifiant d'utilisateur ; tri par nombre de souhaiteurs puis titre. */
    public function testLaReponseNeContientNiEmailNiIdentifiantDeMembre(): void
    {
        $client = static::createClient();
        $b = $this->register($client, 'tb-s09-b@example.test');
        $this->register($client, 'tb-s09-a@example.test');
        $this->register($client, 'tb-s09-c@example.test');
        $un = $this->jeu('Zztb S09 un');
        $deux = $this->jeu('Zztb S09 deux');
        foreach ([$un, $deux] as $jeu) {
            $this->posseder('tb-s09-b@example.test', $jeu);
        }
        $this->souhaite('tb-s09-a@example.test', $un, 'Alice');
        $this->souhaite('tb-s09-a@example.test', $deux, 'Alice');
        $this->souhaite('tb-s09-c@example.test', $deux, 'Carl');

        $liste = $this->liste($client, $b);
        $corps = $client->getResponse()->getContent();

        self::assertSame([$deux, $un], array_column(array_column($liste, 'game'), 'id'));
        self::assertSame(['game', 'wishers'], array_keys($liste[0]));
        self::assertSame(['names', 'others'], array_keys($liste[0]['wishers']));
        self::assertStringNotContainsString('tb-s09', $corps);
        self::assertStringNotContainsString('userId', $corps);
        self::assertStringNotContainsString('user_id', $corps);
    }

    private function souhaite(string $email, int $jeu, ?string $partage): void
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game_feedback (user_id, game_id, verdict) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 'want_to_play') ON CONFLICT DO NOTHING",
            [$email, $jeu],
        );
        if (null !== $partage) {
            // Le nom affiché est celui du compte ; la ligne de `wish_sharing` ne porte que le consentement.
            $conn->executeStatement('UPDATE app_user SET display_name = ? WHERE email = ?', [$partage, $email]);
            $conn->executeStatement(
                'INSERT INTO wish_sharing (user_id) VALUES ((SELECT id FROM app_user WHERE email = ?)) ON CONFLICT (user_id) DO NOTHING',
                [$email],
            );
        }
    }

    private function posseder(string $email, int $jeu): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO user_game (user_id, game_id, origin) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, 'manual')",
            [$email, $jeu],
        );
    }

    private function jeu(string $nom): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, created_at) VALUES (?, ?, '[]', '[]', '[]', '[]', NOW())",
            ['zztb'.md5($nom), $nom],
        );

        return (int) $conn->lastInsertId();
    }
}
