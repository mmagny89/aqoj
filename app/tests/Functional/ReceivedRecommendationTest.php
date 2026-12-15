<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F23 : recommandation signée, réception (`GET /api/user/recommendations`, `PUT …/{id}/dismiss`). */
final class ReceivedRecommendationTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function animateur(KernelBrowser $client, string $email): string
    {
        $token = $this->register($client, $email);
        $this->conn()->executeStatement('UPDATE app_user SET is_animator = TRUE WHERE email = ?', [$email]);

        return $token;
    }

    private function jeu(string $nom): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[]', FALSE, '[]', '[]', '[]', NOW())",
            ['zrr'.md5($nom), $nom],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }

    private function id(string $email): int
    {
        return (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
    }

    private function envoyer(KernelBrowser $client, string $token, int $jeu, mixed $dest, string $mot = 'À essayer !', string $nom = 'Camille'): void
    {
        $this->call($client, 'POST', '/api/recommendations', ['gameId' => $jeu, 'recipient' => $dest, 'authorName' => $nom, 'note' => $mot], $token);
        self::assertResponseStatusCodeSame(204);
    }

    /** @return list<array<string, mixed>> */
    private function lire(KernelBrowser $client, string $token): array
    {
        $r = $this->call($client, 'GET', '/api/user/recommendations', null, $token);
        self::assertResponseIsSuccessful();

        return array_values($r);
    }

    private function recoId(int $jeu, ?string $emailDest = null): int
    {
        return (int) $this->conn()->fetchOne(
            null === $emailDest
                ? 'SELECT id FROM association_recommendation WHERE game_id = ? AND recipient_id IS NULL'
                : 'SELECT r.id FROM association_recommendation r JOIN app_user u ON u.id = r.recipient_id WHERE r.game_id = ? AND u.email = ?',
            null === $emailDest ? [$jeu] : [$jeu, $emailDest],
        );
    }

    /** F23-S01 */
    public function testUneRecommandationAdresseeAuMembreApparaitAvecSonMot(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s01-a@example.test');
        $a = $this->register($client, 'rcv-s01-m@example.test');
        $jeu = $this->jeu('Zzrcv S01');
        $this->envoyer($client, $anim, $jeu, ['email' => 'rcv-s01-m@example.test'], 'Un régal à quatre');

        $liste = $this->lire($client, $a);

        self::assertCount(1, $liste);
        self::assertSame('Un régal à quatre', $liste[0]['note']);
        self::assertSame('Camille', $liste[0]['authorName']);
        self::assertSame($jeu, $liste[0]['game']['id']);
        self::assertArrayHasKey('id', $liste[0]);
        self::assertArrayHasKey('createdAt', $liste[0]);
    }

    /** F23-S02 */
    public function testUneRecommandationPourUnAutreMembreNeSVoitPasEtSonDismissRend404(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s02-a@example.test');
        $this->register($client, 'rcv-s02-a2@example.test');
        $b = $this->register($client, 'rcv-s02-b@example.test');
        $jeu = $this->jeu('Zzrcv S02');
        $this->envoyer($client, $anim, $jeu, ['email' => 'rcv-s02-a2@example.test']);

        self::assertSame([], $this->lire($client, $b));
        $this->call($client, 'PUT', '/api/user/recommendations/'.$this->recoId($jeu, 'rcv-s02-a2@example.test').'/dismiss', null, $b);
        self::assertResponseStatusCodeSame(404);
        $this->call($client, 'PUT', '/api/user/recommendations/999999999/dismiss', null, $b);
        self::assertResponseStatusCodeSame(404);
    }

    /** F23-S03 */
    public function testToutesLesRecommandationsTousApparaissentSaufChezLAuteur(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s03-a@example.test');
        $a = $this->register($client, 'rcv-s03-m1@example.test');
        $b = $this->register($client, 'rcv-s03-m2@example.test');
        $jeu = $this->jeu('Zzrcv S03');
        $this->envoyer($client, $anim, $jeu, 'all');
        // Arrivé après l'envoi : il la voit aussi.
        $tard = $this->register($client, 'rcv-s03-m3@example.test');

        self::assertCount(1, $this->lire($client, $a));
        self::assertCount(1, $this->lire($client, $b));
        self::assertCount(1, $this->lire($client, $tard));
        self::assertSame([], $this->lire($client, $anim));
        $this->call($client, 'PUT', '/api/user/recommendations/'.$this->recoId($jeu).'/dismiss', null, $anim);
        self::assertResponseStatusCodeSame(404);
    }

    /** F23-S04 */
    public function testEcarteeElleDisparaitEtLeRejeuRend204(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s04-a@example.test');
        $a = $this->register($client, 'rcv-s04-m@example.test');
        $b = $this->register($client, 'rcv-s04-n@example.test');
        $jeu = $this->jeu('Zzrcv S04');
        $this->envoyer($client, $anim, $jeu, 'all');
        $id = $this->recoId($jeu);

        $this->call($client, 'PUT', "/api/user/recommendations/$id/dismiss", null, $a);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->lire($client, $a));
        $this->call($client, 'PUT', "/api/user/recommendations/$id/dismiss", null, $a);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->lire($client, $b), 'L\'écartement est personnel.');
        self::assertSame(1, (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM recommendation_dismissal WHERE recommendation_id = ?', [$id]));
    }

    /** F23-S05 */
    public function testExpireeOuJeuPasInteresseAbsente(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s05-a@example.test');
        $a = $this->register($client, 'rcv-s05-m@example.test');
        $expiree = $this->jeu('Zzrcv S05 expirée');
        $refuse = $this->jeu('Zzrcv S05 refusé');
        $bof = $this->jeu('Zzrcv S05 bof');
        $ok = $this->jeu('Zzrcv S05 ok');
        foreach ([$expiree, $refuse, $bof, $ok] as $j) {
            $this->envoyer($client, $anim, $j, 'all');
        }
        $this->conn()->executeStatement("UPDATE association_recommendation SET expires_at = NOW() - INTERVAL '1 minute' WHERE game_id = ?", [$expiree]);
        $this->call($client, 'PUT', "/api/games/$refuse/feedback", ['verdict' => 'not_interested'], $a);
        $this->call($client, 'PUT', "/api/games/$bof/feedback", ['verdict' => 'played_meh'], $a);

        $liste = $this->lire($client, $a);

        self::assertSame([$ok], array_map(static fn (array $r): int => $r['game']['id'], $liste));
        $this->call($client, 'PUT', '/api/user/recommendations/'.$this->recoId($expiree).'/dismiss', null, $a);
        self::assertResponseStatusCodeSame(404);
    }

    /** F23-S06 */
    public function testCinqAuPlusLePlusRecentDAbordEtUnSeulParJeu(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s06-a@example.test');
        $autre = $this->animateur($client, 'rcv-s06-b@example.test');
        $a = $this->register($client, 'rcv-s06-m@example.test');
        $jeux = [];
        for ($i = 1; $i <= 7; ++$i) {
            $jeux[$i] = $this->jeu("Zzrcv S06 $i");
            $this->envoyer($client, $anim, $jeux[$i], 'all');
            $this->conn()->executeStatement('UPDATE association_recommendation SET created_at = NOW() - make_interval(mins => ?) WHERE game_id = ?', [8 - $i, $jeux[$i]]);
        }
        // Même jeu conseillé deux fois (à moi, puis à tous) : la plus récente l'emporte.
        $this->envoyer($client, $autre, $jeux[7], ['email' => 'rcv-s06-m@example.test'], 'Mot le plus récent', 'Dana');

        $liste = $this->lire($client, $a);

        self::assertCount(5, $liste);
        self::assertSame([$jeux[7], $jeux[6], $jeux[5], $jeux[4], $jeux[3]], array_map(static fn (array $r): int => $r['game']['id'], $liste));
        self::assertSame('Mot le plus récent', $liste[0]['note']);
        self::assertSame('Dana', $liste[0]['authorName']);
    }

    /** F23-S07 */
    public function testLaReponseNePorteNiAuteurNiCible(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s07-a@example.test');
        $a = $this->register($client, 'rcv-s07-m@example.test');
        $this->envoyer($client, $anim, $this->jeu('Zzrcv S07'), ['email' => 'rcv-s07-m@example.test']);
        $this->envoyer($client, $anim, $this->jeu('Zzrcv S07 bis'), 'all');

        $this->call($client, 'GET', '/api/user/recommendations', null, $a);
        $brut = (string) $client->getResponse()->getContent();

        self::assertSame(['authorName', 'createdAt', 'game', 'id', 'note'], $this->cles($this->lire($client, $a)[0]));
        foreach (['authorId', 'author_id', 'author"', 'recipient', 'target', 'rcv-s07-a@example.test'] as $interdit) {
            self::assertStringNotContainsString($interdit, $brut);
        }
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return list<string>
     */
    private function cles(array $ligne): array
    {
        $cles = array_keys($ligne);
        sort($cles);

        return $cles;
    }

    /** F23-S08 */
    public function testLe121eEcartementDeLHeureRecoitUn429(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s08-a@example.test');
        $a = $this->register($client, 'rcv-s08-m@example.test');
        $jeu = $this->jeu('Zzrcv S08');
        $this->envoyer($client, $anim, $jeu, 'all');
        $id = $this->recoId($jeu);

        for ($i = 1; $i <= 120; ++$i) {
            $this->call($client, 'PUT', "/api/user/recommendations/$id/dismiss", null, $a);
            self::assertResponseStatusCodeSame(204, "écartement $i");
        }
        $this->call($client, 'PUT', "/api/user/recommendations/$id/dismiss", null, $a);

        self::assertResponseStatusCodeSame(429);
        self::assertTrue($client->getResponse()->headers->has('Retry-After'));
    }

    /** F23-S09 */
    public function testLaSuppressionDuCompteOuDeLEnvoiSupprimeLesEcartements(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client, 'rcv-s09-a@example.test');
        $a = $this->register($client, 'rcv-s09-m@example.test');
        $b = $this->register($client, 'rcv-s09-n@example.test');
        $jeu1 = $this->jeu('Zzrcv S09 un');
        $jeu2 = $this->jeu('Zzrcv S09 deux');
        $this->envoyer($client, $anim, $jeu1, 'all');
        $this->envoyer($client, $anim, $jeu2, 'all');
        $id1 = $this->recoId($jeu1);
        $id2 = $this->recoId($jeu2);
        foreach ([$a, $b] as $token) {
            $this->call($client, 'PUT', "/api/user/recommendations/$id1/dismiss", null, $token);
            $this->call($client, 'PUT', "/api/user/recommendations/$id2/dismiss", null, $token);
        }
        $compte = fn (string $where, array $p): int => (int) $this->conn()->fetchOne("SELECT COUNT(*) FROM recommendation_dismissal WHERE $where", $p);
        self::assertSame(4, $compte('recommendation_id IN (?, ?)', [$id1, $id2]));

        $this->conn()->executeStatement('DELETE FROM association_recommendation WHERE id = ?', [$id1]);
        self::assertSame(0, $compte('recommendation_id = ?', [$id1]));
        $this->conn()->executeStatement('DELETE FROM app_user WHERE id = ?', [$this->id('rcv-s09-m@example.test')]);
        self::assertSame(1, $compte('recommendation_id = ?', [$id2]), 'Reste celui de l\'autre membre.');
    }
}
