<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\UniverseResolver;
use App\Service\Universes;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class UniversTest extends ApiTestCase
{
    // Critère : les 82 catégories ont un univers ou `hidden`, aucune orpheline (F02-S05)
    public function testChaqueCategorieAUnUniversOuEstMasquee(): void
    {
        $connection = static::getContainer()->get(Connection::class);

        self::assertSame(82, (int) $connection->fetchOne('SELECT COUNT(*) FROM theme_mapping'));
        $groupes = $connection->fetchFirstColumn('SELECT DISTINCT theme_group FROM theme_mapping');
        foreach ($groupes as $groupe) {
            self::assertTrue(Universes::isGroup($groupe), $groupe);
        }
        self::assertSame(0, (int) $connection->fetchOne("SELECT COUNT(*) FROM theme_mapping WHERE theme_group IN ('universe','historical','society','culture','game_type')"));
        self::assertSame('histoire', $connection->fetchOne("SELECT theme_group FROM theme_mapping WHERE bgg_category = 'Korean War'"));
        self::assertSame('hidden', $connection->fetchOne("SELECT theme_group FROM theme_mapping WHERE bgg_category = 'Sports'"));
    }

    // F02-S05 : la base refuse un groupe hors liste
    public function testUnGroupeHorsListeEstRefuseParLaBase(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('chk_theme_mapping_group');
        static::getContainer()->get(Connection::class)->executeStatement("INSERT INTO theme_mapping (bgg_category, theme_group, theme_label) VALUES ('Zz', 'society', 'Zz')");
    }

    // Critère : GET /api/theme-mappings rend dix univers
    public function testLApiPubliqueRendDixUnivers(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'joueur-univers@example.test');

        $body = $this->call($client, 'GET', '/api/theme-mappings', token: $token);

        self::assertResponseIsSuccessful();
        self::assertCount(10, $body);
        $histoire = array_values(array_filter($body, static fn (array $u): bool => 'histoire' === $u['key']))[0];
        self::assertSame('Histoire', $histoire['label']);
        self::assertContains('Korean War', $histoire['bggCategories']);
        $toutes = array_merge(...array_column($body, 'bggCategories'));
        self::assertNotContains('Sports', $toutes);
        self::assertNotContains('Dice', $toutes);
    }

    // F02-S01 : le filtre « Histoire » retrouve un jeu catégorisé Korean War
    public function testLeFiltreHistoireRetrouveUnJeuKoreanWar(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'joueur-histoire@example.test');
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO game (bgg_id, name, source, created_at, min_players, max_players, playing_time, complexity, rating_bgg, users_rated, categories, mechanics, year_published)
             VALUES (990501, 'Zzkorea', 'bgg_api', NOW(), 2, 4, 60, 2.5, 7.5, 900, '[\"Wargame\", \"Korean War\"]', '[\"Dice Rolling\"]', 2015)"
        );

        $histoire = array_values(array_filter(
            $this->call($client, 'GET', '/api/theme-mappings', token: $token),
            static fn (array $u): bool => 'histoire' === $u['key'],
        ))[0];
        $query = http_build_query(['scope' => 'discover', 'categories' => $histoire['bggCategories']]);
        $body = $this->call($client, 'GET', '/api/games/recommendation?'.$query, token: $token);

        self::assertResponseIsSuccessful();
        self::assertContains('Zzkorea', array_map(static fn (array $i): string => $i['game']['name'], $body['items']));
    }

    // F02-S02 : trois catégories du même univers donnent un seul libellé
    public function testTroisCategoriesDuMemeUniversDonnentUnSeulLibelle(): void
    {
        static::bootKernel();
        $resolver = static::getContainer()->get(UniverseResolver::class);

        $universes = $resolver->forCategories(['Medieval', 'Ancient', 'Korean War', 'Fantasy']);

        self::assertSame(['fantastique', 'histoire'], array_column($universes, 'key'));
        self::assertSame(['Fantastique', 'Histoire'], array_column($universes, 'label'));
    }

    // F02-S03 : une catégorie inconnue ou masquée est ignorée sans erreur
    public function testUneCategorieInconnueOuMasqueeEstIgnoree(): void
    {
        static::bootKernel();
        $resolver = static::getContainer()->get(UniverseResolver::class);

        self::assertSame([], $resolver->forCategories(['Zz Nouvelle Categorie', 'Sports', 'Dice']));
        self::assertSame(['histoire'], array_column($resolver->forCategories(['Zz Nouvelle Categorie', 'Medieval']), 'key'));
    }

    // F02-S03 (fiche) : la fiche d'un jeu expose ses univers dédoublonnés
    public function testLaFicheExposeSesUniversSansDoublon(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'joueur-fiche@example.test');
        $connection = static::getContainer()->get(Connection::class);
        $connection->executeStatement(
            "INSERT INTO game (bgg_id, name, source, created_at, last_fetch_attempt_at, categories, mechanics)
             VALUES (990502, 'Zzfiche', 'bgg_api', NOW(), NOW(), '[\"Medieval\", \"Ancient\", \"Zz Nouvelle\", \"Sports\"]', '[]')"
        );
        $id = (int) $connection->fetchOne("SELECT id FROM game WHERE bgg_id = '990502'");

        $body = $this->call($client, 'GET', '/api/games/'.$id, token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['Histoire'], array_column($body['universes'], 'label'));
    }

    // Critère : l'admin déplace une catégorie d'un univers à l'autre sans code ; libellé et emoji suivent
    public function testLAdminDeplaceUneCategorieEtRefuseUnUniversInconnu(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        $id = (int) static::getContainer()->get(Connection::class)->fetchOne("SELECT id FROM theme_mapping WHERE bgg_category = 'Korean War'");

        $this->call($client, 'PUT', '/api/admin/theme-mappings/'.$id, ['themeGroup' => 'horreur', 'themeLabel' => 'Libellé libre'], $token);
        self::assertResponseIsSuccessful();
        $row = static::getContainer()->get(Connection::class)->fetchAssociative('SELECT theme_group, theme_label FROM theme_mapping WHERE id = ?', [$id]);
        self::assertSame(['theme_group' => 'horreur', 'theme_label' => 'Horreur'], $row);

        $this->call($client, 'PUT', '/api/admin/theme-mappings/'.$id, ['themeGroup' => 'historical'], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call($client, 'PUT', '/api/admin/theme-mappings/'.$id, ['themeGroup' => ['sf']], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call($client, 'POST', '/api/admin/theme-mappings', ['bggCategory' => 'Zz Tableau', 'themeGroup' => 5], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call($client, 'PUT', '/api/admin/theme-mappings/'.$id, ['themeGroup' => 'hidden'], $token);
        self::assertResponseIsSuccessful();
    }

    // Critère : une nouvelle catégorie est « non mappée » et n'apparaît pas côté joueur
    public function testUneNouvelleCategorieNEstPasAffichee(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO game (bgg_id, name, source, created_at, categories, mechanics) VALUES (990503, 'Zzneuf', 'bgg_csv', NOW(), '[\"Zz Nouvelle Categorie\"]', '[]')"
        );

        $publics = array_merge(...array_column($this->call($client, 'GET', '/api/theme-mappings', token: $token), 'bggCategories'));
        self::assertNotContains('Zz Nouvelle Categorie', $publics);

        $nonMappees = array_column($this->call($client, 'GET', '/api/admin/theme-mappings/unmapped', token: $token), 'bgg_category');
        self::assertContains('Zz Nouvelle Categorie', $nonMappees);
    }

    // F02-S04 : la table admin n'est lisible et modifiable que par un admin (401 anonyme, 403 joueur)
    public function testLaTableAdminEstReserveeAUnAdmin(): void
    {
        $client = static::createClient();
        $joueur = $this->register($client, 'joueur-droits@example.test');
        $id = (int) static::getContainer()->get(Connection::class)->fetchOne("SELECT id FROM theme_mapping WHERE bgg_category = 'Fantasy'");

        foreach ([['GET', '/api/admin/theme-mappings'], ['PUT', '/api/admin/theme-mappings/'.$id]] as [$method, $uri]) {
            $this->call($client, $method, $uri, 'PUT' === $method ? ['themeGroup' => 'sf'] : null);
            self::assertResponseStatusCodeSame(401, $uri);
            $this->call($client, $method, $uri, 'PUT' === $method ? ['themeGroup' => 'sf'] : null, $joueur);
            self::assertResponseStatusCodeSame(403, $uri);
        }
        self::assertSame('fantastique', static::getContainer()->get(Connection::class)->fetchOne('SELECT theme_group FROM theme_mapping WHERE id = ?', [$id]));
    }

    private function adminToken(KernelBrowser $client): string
    {
        $token = $this->register($client, 'admin-univers@example.test');
        static::getContainer()->get(Connection::class)->executeStatement("UPDATE app_user SET is_admin = TRUE WHERE email = 'admin-univers@example.test'");

        return $token;
    }
}
