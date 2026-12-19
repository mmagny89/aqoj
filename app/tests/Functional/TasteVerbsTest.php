<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\NeighbourSnapshot;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** F06 : goûts, profil et voisins sur les verbes d'action et les familles grand public. */
final class TasteVerbsTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /** @param list<string> $verbes @param list<string> $familles */
    private function jeu(string $nom, array $verbes = [], array $familles = [], int $votes = 3000, float $note = 7.2, float $poids = 2.0): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics, year_published, rating_bgg, users_rated, is_expansion, action_verbs, audience_families, created_at)
             VALUES (?, ?, 2, 4, 45, ?, '[\"Economic\"]', '[\"Dice Rolling\"]', 2018, ?, ?, false, ?, ?, NOW())",
            ['zz'.md5($nom), $nom, $poids, $note, $votes, json_encode($verbes), json_encode($familles)],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE bgg_id = ?', ['zz'.md5($nom)]);
    }

    private function possede(string $email, int $gameId, int $note): void
    {
        $this->conn()->executeStatement(
            'INSERT INTO user_game (user_id, game_id, bgg_user_rating) VALUES ((SELECT id FROM app_user WHERE email = ?), ?, ?)',
            [$email, $gameId, $note],
        );
    }

    // F06-S03 : un goût hors liste blanche est refusé (400), les huit familles grand public sont acceptées
    public function testUnGoutHorsListeBlancheEstRefuse(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'blanche@example.test');

        foreach ([['worker_placement'], ['ouvriers'], ['inconnue']] as $familles) {
            $this->call($client, 'PUT', '/api/user/taste', ['families' => $familles], $token);
            self::assertResponseStatusCodeSame(400);
        }

        $reponse = $this->call($client, 'PUT', '/api/user/taste', ['families' => ['enfants', 'cooperatif', 'duo', 'enquete', 'ambiance', 'rapide']], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['enfants', 'cooperatif', 'duo', 'enquete', 'ambiance', 'rapide'], $reponse['declaredFamilies']);
    }

    // F06-S04 : recalculer deux fois donne le même résultat
    public function testLeRecalculEstRejouable(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'rejeu@example.test');
        $this->possede('rejeu@example.test', $this->jeu('Zzf06 Rejeu A', ['ouvriers', 'ressources'], ['strategie']), 9);
        $this->possede('rejeu@example.test', $this->jeu('Zzf06 Rejeu B', ['paquet'], ['familial']), 7);

        $premier = $this->call($client, 'POST', '/api/user/preferences/recompute', token: $token);
        $second = $this->call($client, 'POST', '/api/user/preferences/recompute', token: $token);
        unset($premier['updatedAt'], $second['updatedAt']);

        self::assertSame($premier, $second);
        self::assertSame(['ouvriers', 'paquet'], $premier['topEngines']);
        self::assertContains('strategie', $premier['topSupport']);
        self::assertContains('ressources', $premier['rankedFamilies']);
    }

    // F06-S05 : les goûts d'un autre membre restent inaccessibles
    public function testLesGoutsDUnAutreMembreSontInaccessibles(): void
    {
        $client = static::createClient();
        $moi = $this->register($client, 'moi-gouts@example.test');
        $autre = $this->register($client, 'autre-gouts@example.test');
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']], $autre);

        $mesPrefs = $this->call($client, 'GET', '/api/user/preferences', token: $moi);
        self::assertSame([], $mesPrefs['declaredFamilies'] ?? []);
        self::assertSame([], $this->call($client, 'GET', '/api/games/home-reco', token: $moi)['declared']);
        self::assertSame(['duo'], $this->call($client, 'GET', '/api/games/home-reco', token: $autre)['declared']);
    }

    // F06-S06 : trois jeux « bof » partageant un verbe le retirent du profil déduit, le goût déclaré est conservé
    public function testTroisJeuxBofRetirentLeVerbeDuProfilDeduitMaisPasLeGoutDeclare(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'bofverbe@example.test');
        foreach ([1, 2, 3] as $i) {
            $id = $this->jeu("Zzf06 Bof $i", ['encheres', 'paquet'], ['duo']);
            $this->possede('bofverbe@example.test', $id, 8);
        }

        self::assertEqualsCanonicalizing(['encheres', 'paquet', 'duo'], $this->call($client, 'GET', '/api/games/home-reco', token: $token)['families']);

        foreach ($this->conn()->fetchFirstColumn("SELECT id FROM game WHERE name LIKE 'Zzf06 Bof %'") as $id) {
            $this->call($client, 'PUT', "/api/games/$id/feedback", ['verdict' => 'played_meh'], $token);
        }
        self::assertSame([], $this->call($client, 'GET', '/api/games/home-reco', token: $token)['families']);

        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']], $token);
        $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);
        self::assertSame(['duo'], $reco['families']);
        self::assertSame(['duo'], $reco['declared']);
    }

    // Critère : goûts remis à zéro -> démarrage à froid, puis rappel de déclarer (declared vide)
    public function testDesGoutsRemisAZeroDonnentLeDemarrageAFroid(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'zero@example.test');
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']], $token);
        $this->conn()->executeStatement("UPDATE user_preference SET declared_families = '[]'");

        $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);

        self::assertTrue($reco['coldStart']);
        self::assertSame([], $reco['declared']);
        self::assertSame([], $reco['families']);
    }

    // Critère : aucun filtre dur pour donnée absente ; `verbs=` et `families=` ne retiennent que ce que le joueur demande
    public function testUnJeuSansVerbeResteProposeEtLesFiltresRetiennentCeQuiEstDemande(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'sansverbe@example.test');
        foreach ([['Zzf06 Sans Verbe', [], []], ['Zzf06 Ouvriers', ['ouvriers'], ['strategie']], ['Zzf06 Paquet', ['paquet'], []]] as [$nom, $verbes, $familles]) {
            $this->possede('sansverbe@example.test', $this->jeu($nom, $verbes, $familles), 7);
        }
        $noms = fn (string $query): array => array_column(array_column(
            $this->call($client, 'GET', '/api/games/recommendation?scope=collection'.$query, token: $token)['items'],
            'game',
        ), 'name');

        self::assertEqualsCanonicalizing(['Zzf06 Sans Verbe', 'Zzf06 Ouvriers', 'Zzf06 Paquet'], $noms(''));
        self::assertSame(['Zzf06 Ouvriers'], $noms('&verbs[]=ouvriers'));
        self::assertSame(['Zzf06 Ouvriers'], $noms('&families[]=strategie'));
        // Une clé inconnue est ignorée : aucun jeu écarté.
        self::assertCount(3, $noms('&verbs[]=worker_placement'));
    }

    // F06-S07 : la photographie des cinq premiers voisins se compare avant / après
    public function testLesCinqPremiersVoisinsSeComparentAvantApres(): void
    {
        static::bootKernel();
        $ref = $this->jeu('Zzf06 Ref', ['ouvriers', 'ressources']);
        $voisins = [];
        foreach (range(1, 6) as $i) {
            $voisins[$i] = $this->jeu("Zzf06 Voisin $i", $i <= 5 ? ['ouvriers', 'ressources'] : ['chance'], [], 3000 - $i);
        }
        $service = static::getContainer()->get(NeighbourSnapshot::class);
        $bggRef = 'zz'.md5('Zzf06 Ref');

        $avant = $service->take([$bggRef]);
        self::assertCount(5, $avant[$bggRef]['neighbours']);

        // Le sixième voisin gagne les mêmes verbes que le jeu de référence et prend la place d'un autre.
        $this->conn()->executeStatement('UPDATE game SET action_verbs = ?, rating_bgg = 9.5, users_rated = 99000 WHERE id = ?', [json_encode(['ouvriers', 'ressources']), $voisins[6]]);
        // Le premier relevé a chargé ce jeu (même mécanique que la référence) : sans vider l'unité de travail, la copie périmée serait relue.
        static::getContainer()->get('doctrine')->getManager()->clear();
        $apres = $service->take([$bggRef]);
        $rapport = NeighbourSnapshot::compare($avant, $apres)[$bggRef];

        self::assertSame(4, $rapport['kept']);
        self::assertCount(1, $rapport['entered']);
        self::assertSame(['Zzf06 Voisin 6'], $rapport['entered']);
        self::assertCount(1, $rapport['left']);

        // La commande écrit puis relit la photographie.
        $fichier = sys_get_temp_dir().'/f06-voisins-'.bin2hex(random_bytes(4)).'.json';
        $application = new Application(static::$kernel);
        $commande = new CommandTester($application->find('app:similarity:compare'));
        $commande->execute(['bgg-ids' => [$bggRef], '--save' => $fichier]);
        $commande->execute(['bgg-ids' => [$bggRef], '--against' => $fichier]);
        self::assertStringContainsString('5 voisins sur 5 conservés', $commande->getDisplay());
        unlink($fichier);
    }

    // Critère : le recalcul des préférences de tous les membres ne touche pas aux goûts déclarés
    public function testLeRecalculDeTousLesMembresGardeLesGoutsDeclares(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'tous@example.test');
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['enquete']], $token);
        $this->possede('tous@example.test', $this->jeu('Zzf06 Tous', ['territoires']), 8);

        $application = new Application(static::$kernel);
        $commande = new CommandTester($application->find('app:recompute-preferences'));
        $commande->execute([]);

        $prefs = $this->call($client, 'GET', '/api/user/preferences', token: $token);
        self::assertSame(['enquete'], $prefs['declaredFamilies']);
        self::assertSame(['territoires'], $prefs['topEngines']);
    }

    // Critère : « Pourquoi ce jeu ? » cite des verbes en langage courant
    public function testPourquoiCiteLesVerbesEnLangageCourant(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'courant@example.test');
        $this->possede('courant@example.test', $this->jeu('Zzf06 Aime', ['ouvriers'], [], 5000), 9);
        $this->jeu('Zzf06 Propose', ['ouvriers'], [], 2000);
        $this->conn()->executeStatement('UPDATE game SET year_published = ? WHERE name = ?', [(int) date('Y'), 'Zzf06 Propose']);

        $items = $this->call($client, 'GET', '/api/games/home-reco', token: $token)['recent'];
        $why = null;
        foreach ($items as $item) {
            if ('Zzf06 Propose' === $item['game']['name']) {
                $why = $item['why'];
            }
        }

        self::assertSame(['ouvriers'], $why['families']);
        self::assertSame(['placer ses ouvriers'], $why['labels']);
    }
}
