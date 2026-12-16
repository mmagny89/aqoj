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
    private function envoyer(KernelBrowser $client, string $token, int $jeu, mixed $nom = 'Camille', mixed $mot = 'À essayer !'): array
    {
        $corps = ['gameId' => $jeu, 'authorName' => $nom];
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

    /** F22-S01 : un conseil s'adresse à tous ; un ancien champ « recipient » est ignoré. */
    public function testLAnimateurConseilleUnJeuATous(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s01-a@example.test');
        $this->register($client, 'rec-s01-m@example.test');
        $jeu = $this->jeu('Zzrec S01');

        $this->call($client, 'POST', '/api/recommendations', ['gameId' => $jeu, 'recipient' => ['email' => 'rec-s01-m@example.test'], 'authorName' => 'Camille', 'note' => 'À essayer !'], $anim);

        self::assertResponseStatusCodeSame(204);
        $ligne = $this->conn()->fetchAssociative('SELECT * FROM association_recommendation WHERE game_id = ?', [$jeu]);
        self::assertNull($ligne['recipient_id']);
        self::assertSame($this->id('rec-s01-a@example.test'), (int) $ligne['author_id']);
        self::assertSame('Camille', $ligne['author_name']);
        self::assertSame('À essayer !', $ligne['note']);
        self::assertSame(1, $this->lignes($jeu));
        $jours = (int) $this->conn()->fetchOne('SELECT ROUND(EXTRACT(EPOCH FROM (expires_at - created_at)) / 86400) FROM association_recommendation WHERE game_id = ?', [$jeu]);
        self::assertSame(60, $jours);
    }

    /** Le conseil s'affiche sur la fiche du jeu, le même pour tous ; seul son auteur ou un admin peut le retirer. */
    public function testLaFicheDuJeuPorteLeConseil(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-fiche-a@example.test');
        $admin = $this->animateur($client, 'rec-fiche-adm@example.test', true);
        $membre = $this->register($client, 'rec-fiche-m@example.test');
        $jeu = $this->jeu('Zzrec fiche');

        $avant = $this->call($client, 'GET', "/api/games/$jeu", null, $membre);
        self::assertNull($avant['associationRecommendation']);

        $this->envoyer($client, $anim, $jeu, 'Camille', 'Parfait pour débuter');
        $vu = $this->call($client, 'GET', "/api/games/$jeu", null, $membre)['associationRecommendation'];
        self::assertIsArray($vu);
        self::assertSame('Camille', $vu['authorName']);
        self::assertSame('Parfait pour débuter', $vu['note']);
        self::assertFalse($vu['canRemove']);
        self::assertTrue($this->call($client, 'GET', "/api/games/$jeu", null, $anim)['associationRecommendation']['canRemove']);
        self::assertTrue($this->call($client, 'GET', "/api/games/$jeu", null, $admin)['associationRecommendation']['canRemove']);

        $this->conn()->executeStatement("UPDATE association_recommendation SET expires_at = NOW() - INTERVAL '1 day' WHERE game_id = ?", [$jeu]);
        self::assertNull($this->call($client, 'GET', "/api/games/$jeu", null, $membre)['associationRecommendation']);
    }

    /** F22-S05 */
    public function testMembreSimple403EtAnonyme401(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'rec-s05@example.test');
        $jeu = $this->jeu('Zzrec S05');

        $this->envoyer($client, $membre, $jeu);
        self::assertResponseStatusCodeSame(403);

        $this->call($client, 'POST', '/api/recommendations', ['gameId' => $jeu, 'authorName' => 'Camille']);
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
        $jeu = $this->jeu('Zzrec S06');

        $this->envoyer($client, $anim, $jeu, 'Camille', 'Premier mot');
        $this->conn()->executeStatement("UPDATE association_recommendation SET expires_at = NOW() + INTERVAL '2 days' WHERE game_id = ?", [$jeu]);
        $this->envoyer($client, $anim, $jeu, 'Camille', 'Second mot');
        self::assertResponseStatusCodeSame(204);
        $l = $this->conn()->fetchAssociative('SELECT note, expires_at > NOW() + INTERVAL \'59 days\' AS prolonge FROM association_recommendation WHERE game_id = ?', [$jeu]);
        self::assertSame('Second mot', $l['note']);
        self::assertTrue($l['prolonge']);
        self::assertSame(1, $this->lignes($jeu));
    }

    /** F22-S07 */
    public function testLe61eEnvoiDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s07@example.test');
        $jeu = $this->jeu('Zzrec S07');

        for ($i = 1; $i <= 60; ++$i) {
            $this->envoyer($client, $anim, $jeu);
            self::assertResponseStatusCodeSame(204, "envoi $i");
        }
        $this->envoyer($client, $anim, $jeu);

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
            $this->envoyer($client, $anim, $jeu, $nom, $mot);
            self::assertResponseStatusCodeSame(422, $cas);
        }
        self::assertSame(0, $this->lignes($jeu));

        foreach (['2' => 'Al', '30' => str_repeat('é', 30)] as $cas => $nom) {
            $this->envoyer($client, $anim, $jeu, $nom, str_repeat('é', 280));
            self::assertResponseStatusCodeSame(204, "signature de $cas, mot de 280");
        }
        self::assertSame(280, (int) $this->conn()->fetchOne('SELECT char_length(note) FROM association_recommendation WHERE game_id = ?', [$jeu]));

        // Le mot est facultatif ; un mot d'espaces vaut « sans mot ».
        $this->envoyer($client, $anim, $jeu, 'Camille', '   ');
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->conn()->fetchOne('SELECT note FROM association_recommendation WHERE game_id = ?', [$jeu]));

        // Jeu inconnu, extension.
        $this->envoyer($client, $anim, 99999999);
        self::assertResponseStatusCodeSame(404);
        $this->envoyer($client, $anim, $this->jeu('Zzrec S08 ext', true));
        self::assertResponseStatusCodeSame(422);
    }

    /** F22-S09 */
    public function testSentNeRendQueLesConseilsDeLAuteur(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rec-s09-a@example.test');
        $autre = $this->animateur($client, 'rec-s09-b@example.test');
        $jeu = $this->jeu('Zzrec S09');
        $this->envoyer($client, $anim, $jeu, 'Camille', 'Mon mot');
        $this->envoyer($client, $autre, $this->jeu('Zzrec S09 bis'), 'Dominique', 'Pas le mien');

        $reponse = $this->call($client, 'GET', '/api/recommendations/sent', null, $anim);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $reponse['items']);
        $envoi = $reponse['items'][0];
        self::assertSame(['id', 'game', 'authorName', 'note', 'createdAt', 'target'], array_keys($envoi));
        self::assertSame('all', $envoi['target']);
        self::assertSame('Camille', $envoi['authorName']);
        self::assertSame(['id' => $jeu, 'name' => 'Zzrec S09'], $envoi['game']);
        self::assertSame('Camille', $reponse['lastAuthorName']);
        $corps = $client->getResponse()->getContent();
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
        $this->envoyer($client, $anim, $jeu);
        $this->envoyer($client, $anim, $jeu2);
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
    public function testLesJournauxNeContiennentNiMotNiNom(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $anim = $this->animateur($client, 'rec-s13-a@example.test');
        $jeu = $this->jeu('Zzrec S13');
        $journal = new TestHandler();
        /** @var Logger $logger */
        $logger = static::getContainer()->get('logger');
        $logger->pushHandler($journal);

        $this->envoyer($client, $anim, $jeu, 'Signature Unique', 'Motsecretunique');

        $tout = implode("\n", array_map(static fn ($r): string => $r->message.json_encode($r->context), $journal->getRecords()));
        foreach (['Motsecretunique', 'Signature Unique'] as $interdit) {
            self::assertStringNotContainsString($interdit, $tout);
        }
    }
}
