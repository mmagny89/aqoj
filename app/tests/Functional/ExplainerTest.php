<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** F18 : « Qui peut m'expliquer ? » (`PUT` et `DELETE /api/games/{id}/explain`, bloc `explainers` de la fiche). */
final class ExplainerTest extends ApiTestCase
{
    protected function tearDown(): void
    {
        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'libre';
        parent::tearDown();
    }

    /** F18-S01 */
    public function testLePossesseurCocheEtUnAutreMembreVoitLeNomSaisi(): void
    {
        $client = static::createClient();
        $alice = $this->register($client, 'expl-s01-a@example.test');
        $bob = $this->register($client, 'expl-s01-b@example.test');
        $jeu = $this->jeu('Zzex S01');
        $this->posseder('expl-s01-a@example.test', $jeu);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => '  Alice   D. '], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);

        self::assertResponseStatusCodeSame(201);
        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $bob);
        self::assertSame(['names' => ['Alice D.'], 'others' => 0], $fiche['explainers']);
        self::assertNull($fiche['explain'], 'Bob ne possède pas le jeu : pas de case.');
        // Alice ne se voit pas dans la liste, mais voit l'état de sa case.
        $sienne = $this->call($client, 'GET', '/api/games/'.$jeu, null, $alice);
        self::assertSame(['names' => [], 'others' => 0], $sienne['explainers']);
        self::assertSame(['volunteer' => true, 'displayName' => 'Alice D.'], $sienne['explain']);
    }

    /** F18-S02 */
    public function testPosséderUnJeuNAfficheJamaisLeMembre(): void
    {
        $client = static::createClient();
        $this->register($client, 'expl-s02-a@example.test');
        $bob = $this->register($client, 'expl-s02-b@example.test');
        $jeu = $this->jeu('Zzex S02');
        $this->posseder('expl-s02-a@example.test', $jeu);

        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $bob);

        self::assertSame(['names' => [], 'others' => 0], $fiche['explainers']);
    }

    /** F18-S03 */
    public function testUnJeuNonPossedeEstRefuse(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'expl-s03@example.test');
        $jeu = $this->jeu('Zzex S03');

        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $token);
        self::assertNull($fiche['explain']);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Charlie'], $token);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F18-S01 : décochée, le nom disparaît ; S04 : « Je ne l'ai plus » retire aussi le volontariat. */
    public function testDecocherEtNeLAvoirPlusRetirentLeVolontariat(): void
    {
        $client = static::createClient();
        $alice = $this->register($client, 'expl-s04-a@example.test');
        $bob = $this->register($client, 'expl-s04-b@example.test');
        $jeu = $this->jeu('Zzex S04');
        $this->posseder('expl-s04-a@example.test', $jeu);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);
        $this->call($client, 'DELETE', "/api/games/$jeu/explain", null, $alice);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->call($client, 'GET', '/api/games/'.$jeu, null, $bob)['explainers']['names']);

        // F18-S04
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);
        self::assertSame(1, $this->lignes($jeu));
        $this->call($client, 'DELETE', '/api/library/'.$jeu, null, $alice);
        self::assertSame(0, $this->lignes($jeu));
        self::assertSame([], $this->call($client, 'GET', '/api/games/'.$jeu, null, $bob)['explainers']['names']);
    }

    /** F18-S04 : le nettoyage de ludothèque emporte les volontariats des jeux importés, pas ceux des jeux saisis à la main. */
    public function testLeNettoyageDeLudothequeRetireLesVolontariatsDesJeuxSupprimes(): void
    {
        $client = static::createClient();
        $alice = $this->register($client, 'expl-s04b@example.test');
        $importe = $this->jeu('Zzex S04b importé');
        $manuel = $this->jeu('Zzex S04b manuel');
        $this->posseder('expl-s04b@example.test', $importe, 'bgg');
        $this->posseder('expl-s04b@example.test', $manuel, 'manual');
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$importe/explain", null, $alice);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$manuel/explain", null, $alice);

        $user = static::getContainer()->get(\App\Repository\UserRepository::class)->findByEmail('expl-s04b@example.test');
        static::getContainer()->get(\App\Repository\UserGameRepository::class)->clearForUser($user);

        self::assertSame(0, $this->lignes($importe));
        self::assertSame(1, $this->lignes($manuel));
    }

    /** F18-S05 : en mode adhésion, un volontaire dont l'adhésion a expiré n'apparaît plus. */
    public function testUnCompteExpireNApparaitPlus(): void
    {
        $client = static::createClient();
        $expire = $this->register($client, 'expl-s05-exp@example.test');
        $actif = $this->register($client, 'expl-s05-act@example.test');
        $this->register($client, 'expl-s05-vue@example.test');
        $jeu = $this->jeu('Zzex S05');
        foreach (['expl-s05-exp@example.test' => 'Expiré', 'expl-s05-act@example.test' => 'Actif'] as $email => $nom) {
            $this->posseder($email, $jeu);
        }
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Expiré'], $expire);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $expire);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Actif'], $actif);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $actif);

        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement("UPDATE app_user SET membership_number = 'EDJ-0001', membership_expired = TRUE WHERE email = 'expl-s05-exp@example.test'");
        $conn->executeStatement("UPDATE app_user SET membership_number = 'EDJ-0002' WHERE email = 'expl-s05-act@example.test'");
        $conn->executeStatement("UPDATE app_user SET membership_exempt = TRUE WHERE email = 'expl-s05-vue@example.test'");
        $vue = $this->call($client, 'POST', '/api/auth/login', ['email' => 'expl-s05-vue@example.test', 'password' => 'mot-de-passe-solide'])['token'];

        // Hors mode adhésion, tous les comptes comptent.
        self::assertSame(['Actif', 'Expiré'], $this->call($client, 'GET', '/api/games/'.$jeu, null, $vue)['explainers']['names']);

        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'adhesion';
        self::assertSame(['Actif'], $this->call($client, 'GET', '/api/games/'.$jeu, null, $vue)['explainers']['names']);
    }

    /** F18-S06 */
    public function testLeRejeuDuPutNeDoublePasEtMetLeNomAJour(): void
    {
        $client = static::createClient();
        $alice = $this->register($client, 'expl-s06@example.test');
        $jeu = $this->jeu('Zzex S06');
        $this->posseder('expl-s06@example.test', $jeu);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);
        self::assertResponseStatusCodeSame(201);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice B.'], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);
        self::assertResponseStatusCodeSame(200);

        self::assertSame(1, $this->lignes($jeu));
        $fiche = $this->call($client, 'GET', '/api/games/'.$jeu, null, $alice);
        self::assertSame('Alice B.', $fiche['explain']['displayName']);
    }

    /** F18-S07 : doublon refusé en SQL, suppression du compte en cascade. */
    public function testLaCleUniqueRefuseLeDoublonEtLaSuppressionDuCompteCascade(): void
    {
        $client = static::createClient();
        $this->register($client, 'expl-s07@example.test');
        $jeu = $this->jeu('Zzex S07');
        $conn = static::getContainer()->get(Connection::class);
        $sql = "INSERT INTO explainer (user_id, game_id, display_name) VALUES ((SELECT id FROM app_user WHERE email = 'expl-s07@example.test'), $jeu, 'Sam')";
        $conn->executeStatement($sql);

        // Point de sauvegarde : l'échec ne doit pas faire avorter la transaction qui enveloppe le test.
        $conn->executeStatement('SAVEPOINT doublon');
        try {
            $conn->executeStatement($sql);
            self::fail('Le doublon (user, game) aurait dû être refusé.');
        } catch (UniqueConstraintViolationException) {
            $conn->executeStatement('ROLLBACK TO SAVEPOINT doublon');
            self::assertSame(1, $this->lignes($jeu));
        }

        $conn->executeStatement("DELETE FROM app_user WHERE email = 'expl-s07@example.test'");
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F18-S07 : la suppression de la fiche d'un jeu emporte aussi les volontariats. */
    public function testLaSuppressionDuJeuCascade(): void
    {
        $client = static::createClient();
        $this->register($client, 'expl-s07b@example.test');
        $jeu = $this->jeu('Zzex S07b');
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement("INSERT INTO explainer (user_id, game_id, display_name) VALUES ((SELECT id FROM app_user WHERE email = 'expl-s07b@example.test'), $jeu, 'Sam')");

        $conn->executeStatement('DELETE FROM game WHERE id = ?', [$jeu]);

        self::assertSame(0, $this->lignes($jeu));
    }

    /** F18-S08 */
    public function testLaReponseNeContientNiEmailNiIdentifiantDeMembre(): void
    {
        $client = static::createClient();
        $alice = $this->register($client, 'expl-s08-a@example.test');
        $bob = $this->register($client, 'expl-s08-b@example.test');
        $jeu = $this->jeu('Zzex S08');
        $this->posseder('expl-s08-a@example.test', $jeu);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Alice'], $alice);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $alice);

        $this->call($client, 'GET', '/api/games/'.$jeu, null, $bob);
        $corps = $client->getResponse()->getContent();

        self::assertStringNotContainsString('expl-s08', $corps);
        $fiche = json_decode($corps, true);
        self::assertSame(['names', 'others'], array_keys($fiche['explainers']));
        self::assertSame(['Alice'], $fiche['explainers']['names']);
        // Pas d'endpoint par membre ni de liste globale.
        $this->call($client, 'GET', '/api/explainers', null, $bob);
        self::assertResponseStatusCodeSame(404);
    }

    /** F18-S09 */
    public function testLe121eAppelDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'expl-s09@example.test');
        $jeu = $this->jeu('Zzex S09');
        $this->posseder('expl-s09@example.test', $jeu);

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 0 === $i % 2 ? 'DELETE' : 'PUT', "/api/games/$jeu/explain", ['displayName' => 'Dana'], $token);
            self::assertLessThan(300, $client->getResponse()->getStatusCode(), "appel $i");
        }
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Dana'], $token);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $token);

        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($client->getResponse()->headers->get('Retry-After'));
    }

    /** F18-S10 : aucun volontaire, rien ; 25 volontaires, 20 noms triés puis « et 5 autres ». */
    public function testLaListeEstPlafonneeA20NomsTries(): void
    {
        $client = static::createClient();
        $vue = $this->register($client, 'expl-s10-vue@example.test');
        $jeu = $this->jeu('Zzex S10');
        $vide = $this->call($client, 'GET', '/api/games/'.$jeu, null, $vue);
        self::assertSame(['names' => [], 'others' => 0], $vide['explainers']);

        $conn = static::getContainer()->get(Connection::class);
        for ($i = 25; $i >= 1; --$i) {
            // Comptes posés en SQL : l'inscription est plafonnée par adresse IP.
            $email = \sprintf('expl-s10-%02d@example.test', $i);
            $conn->executeStatement("INSERT INTO app_user (email, password_hash, display_name, created_at) VALUES (?, 'x', ?, NOW())", [$email, \sprintf('Membre %02d', $i)]);
            $conn->executeStatement(
                'INSERT INTO explainer (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), ?)',
                [$email, $jeu],
            );
        }

        $bloc = $this->call($client, 'GET', '/api/games/'.$jeu, null, $vue)['explainers'];

        self::assertCount(20, $bloc['names']);
        self::assertSame('Membre 01', $bloc['names'][0]);
        self::assertSame('Membre 20', $bloc['names'][19]);
        self::assertSame(5, $bloc['others']);
    }

    /** F18-S12 */
    public function testLesNomsInvalidesSontRefuses(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'expl-s12@example.test');
        $jeu = $this->jeu('Zzex S12');
        $this->posseder('expl-s12@example.test', $jeu);

        $refuses = [
            'vide' => '',
            'espaces' => '    ',
            'un caractère' => 'A',
            '31 caractères' => str_repeat('a', 31),
            'e-mail' => 'moi@example.com',
            'lien' => 'https://exemple.fr',
            'domaine' => 'www.exemple.fr',
            'octet NUL' => "Al\u{0}ice",
            'absent' => null,
            'pas du texte' => 12,
        ];
        foreach ($refuses as $cas => $nom) {
            $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => $nom], $token);
            self::assertResponseStatusCodeSame(422, $cas);
        }
        self::assertSame(0, $this->lignes($jeu));

        // Bornes acceptées ; les caractères de contrôle et les espaces multiples sont nettoyés.
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => str_repeat('é', 30)], $token);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $token);
        self::assertResponseStatusCodeSame(201);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => "Al\t\n  ice\u{7}"], $token);
        $this->call($client, 'PUT', "/api/games/$jeu/explain", null, $token);
        self::assertSame('Al ice', $this->call($client, 'GET', '/api/games/'.$jeu, null, $token)['explain']['displayName']);
    }

    /** F18 : le nom est pré-rempli avec le dernier utilisé. */
    public function testLeNomEstPreRempliAvecLeDernierUtilise(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'expl-pre@example.test');
        $un = $this->jeu('Zzex pré 1');
        $deux = $this->jeu('Zzex pré 2');
        $this->posseder('expl-pre@example.test', $un);
        $this->posseder('expl-pre@example.test', $deux);
        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Pat'], $token);
        $this->call($client, 'PUT', "/api/games/$un/explain", null, $token);

        $fiche = $this->call($client, 'GET', '/api/games/'.$deux, null, $token);

        self::assertSame(['volunteer' => false, 'displayName' => 'Pat'], $fiche['explain']);
    }

    private function jeu(string $nom): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, categories, mechanics, action_verbs, audience_families, created_at) VALUES (?, ?, '[]', '[]', '[]', '[]', NOW())",
            ['zzex'.md5($nom), $nom],
        );

        return (int) $conn->lastInsertId();
    }

    private function posseder(string $email, int $jeu, string $origine = 'manual'): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, origin) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, ?)',
            [$email, $jeu, $origine],
        );
    }

    private function lignes(int $jeu): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM explainer WHERE game_id = ?', [$jeu]);
    }
}
