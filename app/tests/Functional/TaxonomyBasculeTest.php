<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Game;
use App\Service\GameEnrichmentService;
use App\Service\TaxonomyRecomputer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;

/** F05 (bascule des données du jeu) et F01 (familles grand public), réalisées ensemble. */
final class TaxonomyBasculeTest extends ApiTestCase
{
    private const NOUVELLES_COLONNES = ['actionVerbs', 'isSolo', 'isCampaign', 'audienceFamilies'];

    private function connexion(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /** @param string[] $categories @param string[] $mechanics */
    private function inserer(int $bggId, string $nom, array $categories, array $mechanics, int $max = 4, int $duree = 0, float $poids = 0.0, ?int $age = null): int
    {
        $conn = $this->connexion();
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, source, created_at, categories, mechanics, max_players, playing_time, complexity, min_age, is_expansion)
             VALUES (?, ?, 'bgg_api', NOW(), ?, ?, ?, ?, ?, ?, FALSE)",
            [$bggId, $nom, json_encode($categories), json_encode($mechanics), $max, $duree, $poids, $age],
        );

        return (int) $conn->fetchOne('SELECT id FROM game WHERE bgg_id = ?', [(string) $bggId]);
    }

    /** @return array<string, mixed> */
    private function ligne(int $id): array
    {
        $row = $this->connexion()->fetchAssociative('SELECT action_verbs, is_solo, is_campaign, audience_families FROM game WHERE id = ?', [$id]);

        return [
            'verbs' => json_decode($row['action_verbs'], true),
            'solo' => (bool) $row['is_solo'],
            'campaign' => (bool) $row['is_campaign'],
            'audience' => json_decode($row['audience_families'], true),
        ];
    }

    // F05-S01 : un jeu enrichi reçoit verbes, attributs et familles sans appel supplémentaire
    public function testLEnrichissementPoseVerbesAttributsEtFamilles(): void
    {
        static::bootKernel();
        $service = static::getContainer()->get(GameEnrichmentService::class);

        $game = $service->hydrate(new Game(), [
            'bggId' => '990501',
            'name' => 'Zztaxo Enrichi',
            'minPlayers' => 1,
            'maxPlayers' => 4,
            'playingTime' => 25,
            'complexity' => 2.0,
            'categories' => ['Party Game'],
            'mechanics' => ['Cooperative Game', 'Worker Placement', 'Solo / Solitaire Game', 'Legacy Game'],
        ]);

        self::assertContains('ouvriers', $game->getActionVerbs());
        self::assertTrue($game->isSolo());
        self::assertTrue($game->isCampaign());
        self::assertSame(['cooperatif', 'ambiance', 'rapide'], $game->getAudienceFamilies());
    }

    // F01-S08 : un jeu enrichi après coup voit ses familles recalculées
    public function testUnJeuEnrichiApresCoupVoitSesFamillesRecalculees(): void
    {
        static::bootKernel();
        $service = static::getContainer()->get(GameEnrichmentService::class);
        $game = new Game();
        $game->setBggId('990502')->setName('Zztaxo Apres');
        $service->recomputeFamilies($game);
        self::assertSame([], $game->getAudienceFamilies());

        $service->hydrate($game, ['bggId' => '990502', 'name' => 'Zztaxo Apres', 'minPlayers' => 2, 'maxPlayers' => 2, 'playingTime' => 20, 'complexity' => 1.5, 'categories' => [], 'mechanics' => []]);

        self::assertSame(['duo', 'rapide', 'familial'], $game->getAudienceFamilies());
    }

    // F05-S02 et F01-S05 : la commande rejouée ne réécrit rien
    public function testLaCommandeRejoueeNeReecritAucuneLigne(): void
    {
        static::bootKernel();
        $id = $this->inserer(990503, 'Zztaxo Rejeu', ['Party Game'], ['Worker Placement', 'Solo / Solitaire Game'], duree: 20, poids: 3.0);

        $commande = (new Application(self::$kernel))->find('app:recompute-taxonomy');
        $testeur = new CommandTester($commande);
        $testeur->execute(['--batch-size' => '50']);
        $premier = $this->ligne($id);
        $testeur->assertCommandIsSuccessful();

        self::assertSame(['ouvriers'], $premier['verbs']);
        self::assertTrue($premier['solo']);
        self::assertSame(['ambiance', 'rapide', 'strategie'], $premier['audience']);

        $recomputer = static::getContainer()->get(TaxonomyRecomputer::class);
        $second = $recomputer->recomputeAll(50);

        self::assertSame(0, $second['updated']);
        self::assertGreaterThanOrEqual(1, $second['scanned']);
        self::assertSame($premier, $this->ligne($id));
    }

    // F05-S03 et F01-S06 : colonnes jamais NULL, défauts conservés
    public function testLesColonnesSontNonNullesAvecLeursDefauts(): void
    {
        $conn = $this->connexion();
        $colonnes = $conn->fetchAllAssociative(
            "SELECT column_name, is_nullable, column_default FROM information_schema.columns
             WHERE table_name = 'game' AND column_name IN ('action_verbs', 'is_solo', 'is_campaign', 'audience_families')",
        );

        self::assertCount(4, $colonnes);
        foreach ($colonnes as $colonne) {
            self::assertSame('NO', $colonne['is_nullable'], $colonne['column_name']);
        }
        $defauts = array_column($colonnes, 'column_default', 'column_name');
        self::assertStringContainsString("'[]'", $defauts['action_verbs']);
        self::assertStringContainsString("'[]'", $defauts['audience_families']);
        self::assertSame('false', $defauts['is_solo']);
        self::assertSame('false', $defauts['is_campaign']);
        // F06 : les anciennes colonnes ont disparu de la base.
        self::assertSame(0, (int) $conn->fetchOne("SELECT COUNT(*) FROM information_schema.columns WHERE table_name = 'game' AND column_name IN ('mechanic_families', 'detected_engines', 'primary_engine')"));

        // Un jeu inséré sans rien dire des nouvelles colonnes (non enrichi) garde les défauts.
        $id = $this->inserer(990504, 'Zztaxo Vide', [], []);
        self::assertSame(['verbs' => [], 'solo' => false, 'campaign' => false, 'audience' => []], $this->ligne($id));
    }

    // F05-S05 et F01-S07 : le catalogue de BG-TCG ne porte aucune nouvelle colonne
    public function testLeCatalogueNExposeAucuneNouvelleColonne(): void
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ACCEPT', 'application/json');
        $this->inserer(990505, 'Zztaxo Catalogue', ['Party Game'], ['Cooperative Game'], duree: 20);
        $this->connexion()->executeStatement("UPDATE game SET audience_families = '[\"cooperatif\"]', action_verbs = '[\"equipe\"]', is_solo = TRUE WHERE bgg_id = '990505'");

        $fiche = $this->call($client, 'GET', '/api/catalogue/games/990505');
        $liste = $this->call($client, 'GET', '/api/catalogue/games?name=Zztaxo');

        self::assertResponseIsSuccessful();
        foreach (self::NOUVELLES_COLONNES as $champ) {
            self::assertArrayNotHasKey($champ, $fiche);
            self::assertArrayNotHasKey($champ, array_values($liste)[0]);
        }
        self::assertSame('Zztaxo Catalogue', $fiche['name']);
    }

    // F01 : exposées par GET /api/games*
    public function testLesFamillesSortParLApiDesJeux(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'taxo-api@example.test');
        $id = $this->inserer(990506, 'Zztaxo Expose', [], [], duree: 20);
        $this->connexion()->executeStatement("UPDATE game SET audience_families = '[\"rapide\"]', action_verbs = '[\"chance\"]', is_campaign = TRUE WHERE id = ?", [$id]);

        $fiche = $this->call($client, 'GET', '/api/games/'.$id, token: $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['rapide'], $fiche['audienceFamilies']);
        self::assertSame(['chance'], $fiche['actionVerbs']);
        self::assertTrue($fiche['isCampaign']);
        self::assertFalse($fiche['isSolo']);
        // F03 : les anciens regroupements par famille ne sortent plus de la fiche
        self::assertArrayNotHasKey('mechanicsByFamily', $fiche);
        self::assertArrayNotHasKey('primaryFamilies', $fiche);

        $recherche = $this->call($client, 'GET', '/api/games/search?q=Zztaxo+Expose&local=1', token: $token);
        $trouve = array_values(array_filter($recherche['games'] ?? $recherche, static fn (array $g): bool => 'Zztaxo Expose' === ($g['name'] ?? null)));
        self::assertSame(['rapide'], $trouve[0]['audienceFamilies']);
    }

    // F03 : un univers (catégories BGG) filtre côté serveur la recherche sans texte
    public function testLaRechercheFiltreParCategories(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'taxo-univers@example.test');
        $ville = $this->inserer(990601, 'Zztaxo Ville', ['Economic'], [], duree: 20);
        $this->inserer(990602, 'Zztaxo Fantasy', ['Fantasy'], [], duree: 20);

        $liste = $this->call($client, 'GET', '/api/games/search?categories[]=Economic&categories[]=Trains&maxTime=20', token: $token);

        self::assertResponseIsSuccessful();
        $ids = array_map(static fn (array $g): int => $g['id'], $liste['games'] ?? $liste);
        self::assertContains($ville, $ids);
        foreach ($liste['games'] ?? $liste as $g) {
            self::assertNotSame('Zztaxo Fantasy', $g['name']);
        }
    }

    // F01 : le filtre families= accepte les clés grand public, sans écarter un jeu non enrichi quand il n'y a pas de filtre
    public function testLeFiltreFamiliesAccepteLesNouvellesCles(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'taxo-filtre@example.test');
        $duo = $this->inserer(990507, 'Zztaxo Duo', [], [], max: 2);
        $vide = $this->inserer(990508, 'Zztaxo Vide2', [], []);
        foreach ([$duo, $vide] as $id) {
            $this->connexion()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), ?)', ['taxo-filtre@example.test', $id]);
        }
        $this->connexion()->executeStatement("UPDATE game SET audience_families = '[\"duo\"]' WHERE id = ?", [$duo]);
        $this->connexion()->executeStatement('UPDATE game SET rating_bgg = 7.5, users_rated = 1000, year_published = 2015 WHERE id IN (?, ?)', [$duo, $vide]);

        $filtre = $this->noms($this->call($client, 'GET', '/api/games/recommendation?families[]=duo', token: $token));
        $sans = $this->noms($this->call($client, 'GET', '/api/games/recommendation', token: $token));

        self::assertSame(['Zztaxo Duo'], $filtre);
        self::assertSame(['Zztaxo Duo', 'Zztaxo Vide2'], $sans);
    }

    // F05-S06 : l'admin change un verbe, le recalcul met à jour les jeux concernés
    public function testChangerUnVerbeRecalculeLesJeuxConcernes(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        $id = $this->inserer(990509, 'Zztaxo Verbe', [], ['Zz Mecanique Admin']);
        $mappingId = $this->call($client, 'POST', '/api/admin/mechanic-mappings', ['bggMechanic' => 'Zz Mecanique Admin', 'action' => 'chance'], $token)['id'];

        $this->call($client, 'POST', '/api/admin/mechanic-mappings/recompute', token: $token);
        self::assertSame(['chance'], $this->ligne($id)['verbs']);

        $this->call($client, 'PUT', '/api/admin/mechanic-mappings/'.$mappingId, ['action' => 'moteur'], $token);
        $rapport = $this->call($client, 'POST', '/api/admin/mechanic-mappings/recompute', token: $token);

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(1, $rapport['updated']);
        self::assertSame(['moteur'], $this->ligne($id)['verbs']);
        self::assertContains('strategie', $this->ligne($id)['audience']);
    }

    private function adminToken(KernelBrowser $client): string
    {
        $token = $this->register($client, 'admin-taxo@example.test');
        $this->connexion()->executeStatement("UPDATE app_user SET is_admin = TRUE WHERE email = 'admin-taxo@example.test'");

        return $token;
    }

    /** @return string[] */
    private function noms(array $reponse): array
    {
        $jeux = array_map(static fn ($i) => $i['game'] ?? $i, $reponse['games'] ?? $reponse['items'] ?? $reponse);
        $noms = array_values(array_filter(array_column($jeux, 'name'), static fn ($n) => str_starts_with($n, 'Zztaxo')));
        sort($noms);

        return $noms;
    }
}
