<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;

/** F22 : recommandation signée, envoi (`POST /api/recommendations`, `sent`, `DELETE`, purge). */
final class AssociationRecommendationTest extends ApiTestCase
{
    protected function tearDown(): void
    {
        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'libre';
        parent::tearDown();
    }

    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function animateur(KernelBrowser $client, string $email, bool $admin = false): string
    {
        $token = $this->register($client, $email);
        $this->conn()->executeStatement('UPDATE app_user SET is_animator = TRUE, is_admin = ? WHERE email = ?', [$admin ? 'true' : 'false', $email]);

        return $token;
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[]', ?, '[]', '[]', '[]', NOW())",
            ['zrc'.md5($nom), $nom, $extension ? 'true' : 'false'],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }

    /** @return array<string, mixed> */
    private function envoyer(KernelBrowser $client, string $token, int $jeu, mixed $destinataire, mixed $nom = 'Camille', mixed $mot = 'À essayer !'): array
    {
        $corps = ['gameId' => $jeu, 'recipient' => $destinataire, 'authorName' => $nom];
        if (null !== $mot) {
            $corps['note'] = $mot;
        }

        return $this->call($client, 'POST', '/api/recommendations', $corps, $token);
    }

    private function lignes(int $jeu): int
    {
        return (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM association_recommendation WHERE game_id = ?', [$jeu]);
    }

    private function id(string $email): int
    {
        return (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
    }

    /** F22-S01 */
    public function testLAnimateurEnvoieAUnMembreActif(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s01-a@example.test');
        $this->register($client, 'rec-s01-m@example.test');
        $jeu = $this->jeu('Zzrec S01');

        $this->envoyer($client, $anim, $jeu, ['email' => '  Rec-S01-M@Example.test ']);

        self::assertResponseStatusCodeSame(204);
        $ligne = $this->conn()->fetchAssociative('SELECT * FROM association_recommendation WHERE game_id = ?', [$jeu]);
        self::assertSame($this->id('rec-s01-m@example.test'), (int) $ligne['recipient_id']);
        self::assertSame($this->id('rec-s01-a@example.test'), (int) $ligne['author_id']);
        self::assertSame('Camille', $ligne['author_name']);
        self::assertSame('À essayer !', $ligne['note']);
        $jours = (int) $this->conn()->fetchOne('SELECT ROUND(EXTRACT(EPOCH FROM (expires_at - created_at)) / 86400) FROM association_recommendation WHERE game_id = ?', [$jeu]);
        self::assertSame(60, $jours);
    }

    /** F22-S02 */
    public function testUnEmailInconnuDonneLaMemeReponseSansLigne(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s02-a@example.test');
        $jeu = $this->jeu('Zzrec S02');

        $this->envoyer($client, $anim, $jeu, ['email' => 'personne@example.test']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $client->getResponse()->getContent());
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F22-S02 : s'envoyer à soi-même ne produit rien non plus. */
    public function testSEnvoyerASoiMemeNeFaitRien(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-self@example.test');
        $jeu = $this->jeu('Zzrec self');

        $this->envoyer($client, $anim, $jeu, ['email' => 'rec-self@example.test']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F22-S03 */
    public function testUnCompteExpireEnModeAdhesionNeRecoitRien(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s03-a@example.test');
        $this->register($client, 'rec-s03-exp@example.test');
        $this->register($client, 'rec-s03-ok@example.test');
        $jeu = $this->jeu('Zzrec S03');
        $this->conn()->executeStatement("UPDATE app_user SET membership_number = 'EDJ-9001', membership_expired = TRUE WHERE email = 'rec-s03-exp@example.test'");
        $this->conn()->executeStatement("UPDATE app_user SET membership_number = 'EDJ-9002' WHERE email = 'rec-s03-ok@example.test'");
        $this->conn()->executeStatement("UPDATE app_user SET membership_exempt = TRUE WHERE email = 'rec-s03-a@example.test'");
        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = 'adhesion';

        $this->envoyer($client, $anim, $jeu, ['email' => 'rec-s03-exp@example.test']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->lignes($jeu));

        $this->envoyer($client, $anim, $jeu, ['email' => 'rec-s03-ok@example.test']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->lignes($jeu), 'Un compte à jour reçoit.');
    }

    /** F22-S04 */
    public function testTousLesMembresLaisseLeDestinataireNul(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s04@example.test');
        $jeu = $this->jeu('Zzrec S04');

        $this->envoyer($client, $anim, $jeu, 'all');

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->conn()->fetchOne('SELECT recipient_id FROM association_recommendation WHERE game_id = ?', [$jeu]));
        self::assertSame(1, $this->lignes($jeu));
    }

    /** F22-S05 */
    public function testMembreSimple403EtAnonyme401(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'rec-s05@example.test');
        $jeu = $this->jeu('Zzrec S05');

        $this->envoyer($client, $membre, $jeu, 'all');
        self::assertResponseStatusCodeSame(403);

        $this->call($client, 'POST', '/api/recommendations', ['gameId' => $jeu, 'recipient' => 'all', 'authorName' => 'Camille']);
        self::assertResponseStatusCodeSame(401);

        $this->call($client, 'GET', '/api/recommendations/sent', null, $membre);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F22-S06 */
    public function testLeRejeuMetAJourLaLigneEtProlongeLExpiration(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s06-a@example.test');
        $this->register($client, 'rec-s06-m@example.test');
        $jeu = $this->jeu('Zzrec S06');

        foreach ([['email' => 'rec-s06-m@example.test'], 'all'] as $cible) {
            $this->envoyer($client, $anim, $jeu, $cible, 'Camille', 'Premier mot');
            $this->conn()->executeStatement("UPDATE association_recommendation SET expires_at = NOW() + INTERVAL '2 days' WHERE game_id = ?", [$jeu]);
            $this->envoyer($client, $anim, $jeu, $cible, 'Camille', 'Second mot');
            self::assertResponseStatusCodeSame(204);
            $l = $this->conn()->fetchAssociative('SELECT note, expires_at > NOW() + INTERVAL \'59 days\' AS prolonge FROM association_recommendation WHERE game_id = ? AND (recipient_id IS NULL) = ?', [$jeu, 'all' === $cible ? 'true' : 'false']);
            self::assertSame('Second mot', $l['note']);
            self::assertTrue($l['prolonge']);
        }

        self::assertSame(2, $this->lignes($jeu), 'Une ligne pour le membre, une pour « tous ».');
    }

    /** F22-S07 */
    public function testLe61eEnvoiDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s07@example.test');
        $jeu = $this->jeu('Zzrec S07');

        for ($i = 1; $i <= 60; ++$i) {
            $this->envoyer($client, $anim, $jeu, 'all');
            self::assertResponseStatusCodeSame(204, "envoi $i");
        }
        $this->envoyer($client, $anim, $jeu, 'all');

        self::assertResponseStatusCodeSame(429);
        self::assertNotEmpty($client->getResponse()->headers->get('Retry-After'));
    }

    /** F22-S08 */
    public function testLesLimitesDeLaSignatureEtDuMot(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s08@example.test');
        $jeu = $this->jeu('Zzrec S08');

        $refuses = [
            'signature de 1' => ['A', 'mot'],
            'signature de 31' => [str_repeat('a', 31), 'mot'],
            'signature avec NUL' => ["Ca\u{0}mille", 'mot'],
            'signature avec e-mail' => ['moi@example.com', 'mot'],
            'signature absente' => [null, 'mot'],
            'mot de 281' => ['Camille', str_repeat('é', 281)],
            'mot avec NUL' => ['Camille', "un\u{0}mot"],
            'mot pas du texte' => ['Camille', 12],
        ];
        foreach ($refuses as $cas => [$nom, $mot]) {
            $this->envoyer($client, $anim, $jeu, 'all', $nom, $mot);
            self::assertResponseStatusCodeSame(422, $cas);
        }
        self::assertSame(0, $this->lignes($jeu));

        foreach (['2' => 'Al', '30' => str_repeat('é', 30)] as $cas => $nom) {
            $this->envoyer($client, $anim, $jeu, 'all', $nom, str_repeat('é', 280));
            self::assertResponseStatusCodeSame(204, "signature de $cas, mot de 280");
        }
        self::assertSame(280, (int) $this->conn()->fetchOne('SELECT char_length(note) FROM association_recommendation WHERE game_id = ?', [$jeu]));

        // Le mot est facultatif ; un mot d'espaces vaut « sans mot ».
        $this->envoyer($client, $anim, $jeu, 'all', 'Camille', '   ');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->conn()->fetchOne('SELECT note FROM association_recommendation WHERE game_id = ?', [$jeu]));

        // Jeu et destinataire.
        $this->envoyer($client, $anim, 99999999, 'all');
        self::assertResponseStatusCodeSame(404);
        $this->envoyer($client, $anim, $this->jeu('Zzrec S08 ext', true), 'all');
        self::assertResponseStatusCodeSame(422);
        $this->envoyer($client, $anim, $jeu, ['email' => 'pas-un-email']);
        self::assertResponseStatusCodeSame(422);
        $this->envoyer($client, $anim, $jeu, 'tous');
        self::assertResponseStatusCodeSame(422);
    }

    /** F22-S09 */
    public function testSentNeContientAucuneIdentiteDeDestinataire(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s09-a@example.test');
        $autre = $this->animateur($client, 'rec-s09-b@example.test');
        $this->register($client, 'rec-s09-m@example.test');
        $jeu = $this->jeu('Zzrec S09');
        $this->envoyer($client, $anim, $jeu, ['email' => 'rec-s09-m@example.test'], 'Camille', 'Mon mot');
        $this->envoyer($client, $autre, $jeu, 'all', 'Dominique', 'Pas le mien');

        $reponse = $this->call($client, 'GET', '/api/recommendations/sent', null, $anim);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $reponse['items']);
        $envoi = $reponse['items'][0];
        self::assertSame(['id', 'game', 'authorName', 'note', 'createdAt', 'target'], array_keys($envoi));
        self::assertSame('member', $envoi['target']);
        self::assertSame('Camille', $envoi['authorName']);
        self::assertSame(['id' => $jeu, 'name' => 'Zzrec S09'], $envoi['game']);
        self::assertSame('Camille', $reponse['lastAuthorName']);
        $corps = $client->getResponse()->getContent();
        self::assertStringNotContainsString('rec-s09-m', $corps);
        self::assertStringNotContainsString('recipient', $corps);
        self::assertStringNotContainsString('Pas le mien', $corps);

        // Un envoi expiré n'est plus listé.
        $this->conn()->executeStatement("UPDATE association_recommendation SET expires_at = NOW() - INTERVAL '1 day' WHERE author_id = ?", [$this->id('rec-s09-a@example.test')]);
        self::assertSame([], $this->call($client, 'GET', '/api/recommendations/sent', null, $anim)['items']);
    }

    /** F22-S10 */
    public function testSeulLAuteurOuUnAdminSupprime(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s10-a@example.test');
        $autre = $this->animateur($client, 'rec-s10-b@example.test');
        $admin = $this->animateur($client, 'rec-s10-adm@example.test', true);
        $jeu = $this->jeu('Zzrec S10');
        $jeu2 = $this->jeu('Zzrec S10 bis');
        $this->envoyer($client, $anim, $jeu, 'all');
        $this->envoyer($client, $anim, $jeu2, 'all');
        $premier = (int) $this->conn()->fetchOne('SELECT id FROM association_recommendation WHERE game_id = ?', [$jeu]);
        $second = (int) $this->conn()->fetchOne('SELECT id FROM association_recommendation WHERE game_id = ?', [$jeu2]);

        $this->call($client, 'DELETE', "/api/recommendations/$premier", null, $autre);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->lignes($jeu));

        $this->call($client, 'DELETE', "/api/recommendations/$premier", null, $anim);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->lignes($jeu));

        $this->call($client, 'DELETE', "/api/recommendations/$second", null, $admin);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->lignes($jeu2));
    }

    /** F22-S11 : doublon refusé en SQL, longueur du mot, cascades. */
    public function testLIntegriteEnBase(): void
    {
        $client = static::createClient();
        $this->animateur($client, 'rec-s11-a@example.test');
        $this->register($client, 'rec-s11-m@example.test');
        $jeu = $this->jeu('Zzrec S11');
        $conn = $this->conn();
        $a = $this->id('rec-s11-a@example.test');
        $m = $this->id('rec-s11-m@example.test');
        $insere = static fn (string $dest, string $note = 'x') => $conn->executeStatement(
            "INSERT INTO association_recommendation (game_id, author_id, recipient_id, author_name, note, expires_at)
             VALUES ($jeu, $a, $dest, 'Sam', '$note', NOW() + INTERVAL '1 day')",
        );

        $insere((string) $m);
        $insere('NULL');
        foreach (['(jeu, destinataire)' => (string) $m, '(jeu, tous)' => 'NULL'] as $cas => $dest) {
            $conn->executeStatement('SAVEPOINT doublon');
            try {
                $insere($dest);
                self::fail("Le doublon $cas aurait dû être refusé.");
            } catch (UniqueConstraintViolationException) {
                $conn->executeStatement('ROLLBACK TO SAVEPOINT doublon');
            }
        }
        $conn->executeStatement('SAVEPOINT trop_long');
        try {
            $insere('NULL', str_repeat('x', 281));
            self::fail('Un mot de 281 caractères aurait dû être refusé.');
        } catch (\Doctrine\DBAL\Exception\DriverException) {
            $conn->executeStatement('ROLLBACK TO SAVEPOINT trop_long');
        }

        $conn->executeStatement('DELETE FROM app_user WHERE id = ?', [$m]);
        self::assertSame(1, $this->lignes($jeu), 'Le compte du destinataire emporte son envoi, pas celui à tous.');
        $conn->executeStatement('DELETE FROM game WHERE id = ?', [$jeu]);
        self::assertSame(0, $this->lignes($jeu));
    }

    /** F22-S12 */
    public function testLaPurgeNeSupprimeQueLesExpires(): void
    {
        $client = static::createClient();
        $this->animateur($client, 'rec-s12@example.test');
        $a = $this->id('rec-s12@example.test');
        $vieux = $this->jeu('Zzrec S12 vieux');
        $neuf = $this->jeu('Zzrec S12 neuf');
        foreach ([[$vieux, "NOW() - INTERVAL '1 day'"], [$neuf, "NOW() + INTERVAL '5 days'"]] as [$jeu, $fin]) {
            $this->conn()->executeStatement("INSERT INTO association_recommendation (game_id, author_id, author_name, expires_at) VALUES ($jeu, $a, 'Sam', $fin)");
        }
        $testeur = new CommandTester((new Application(self::$kernel))->find('app:recommendations:purge'));

        $testeur->execute(['--dry-run' => true]);
        self::assertSame(1, $this->lignes($vieux));

        $testeur->execute([]);
        self::assertSame(0, $testeur->getStatusCode());
        self::assertSame(0, $this->lignes($vieux));
        self::assertSame(1, $this->lignes($neuf));
    }

    /** F22-S13 */
    public function testLesJournauxNeContiennentNiEmailNiMotNiNom(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $anim = $this->animateur($client, 'rec-s13-a@example.test');
        $this->register($client, 'rec-s13-m@example.test');
        $jeu = $this->jeu('Zzrec S13');
        $journal = new TestHandler();
        /** @var Logger $logger */
        $logger = static::getContainer()->get('logger');
        $logger->pushHandler($journal);

        $this->envoyer($client, $anim, $jeu, ['email' => 'rec-s13-m@example.test'], 'Signature Unique', 'Motsecretunique');
        $this->envoyer($client, $anim, $jeu, ['email' => 'inconnu-s13@example.test'], 'Signature Unique', 'Motsecretunique');

        $tout = implode("\n", array_map(static fn ($r): string => $r->message.json_encode($r->context), $journal->getRecords()));
        foreach (['rec-s13-m', 'inconnu-s13', 'Motsecretunique', 'Signature Unique'] as $interdit) {
            self::assertStringNotContainsString($interdit, $tout);
        }
    }
}
