<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\AudienceFamilies;
use Doctrine\DBAL\Connection;

final class HomeRecommendationTest extends ApiTestCase
{
    public function testLesNouveautesViennentDuTopBggDesSortiesRecentesEtAVenir(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'froid@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zznouv Suivi', $annee, 2.3, 8.0, 5000, decouvert: true);
        $this->creerJeu('Zznouv AVenir', $annee + 1, 3.0, 7.0, 800);
        $this->creerJeu('Zznouv Discret', $annee, 2.3, 7.5, 60);
        $this->creerJeu('Zznouv Ancien', $annee - 3, 2.3, 8.5, 9000);
        $this->creerJeu('Zznouv Trop Loin', $annee + 3, 2.3, 8.5, 9000);
        $this->creerJeu('Zznouv Mediocre', $annee, 2.3, 4.5, 4000);
        $this->creerJeu('Zznouv Confidentiel', $annee, 2.3, 9.0, 5);
        $this->creerJeu('Zznouv Extension', $annee, 2.3, 8.5, 6000, extension: true);

        $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);

        self::assertResponseIsSuccessful();
        self::assertTrue($reco['coldStart']);
        // Ni extension, ni jeu à moins de 6/10, ni jeu quasi inconnu, ni hors fenêtre.
        $parNom = array_column(array_column($reco['recent'], 'game'), 'name');
        sort($parNom);
        self::assertSame(['Zznouv AVenir', 'Zznouv Discret', 'Zznouv Suivi'], $parNom);
        $tags = [];
        foreach ($reco['recent'] as $r) {
            $tags[$r['game']['name']] = $r['game']['release'];
        }
        self::assertSame('new', $tags['Zznouv Suivi']);
        self::assertSame('upcoming', $tags['Zznouv AVenir']);
        // Arrivé avec l'import initial : jamais « Nouveauté », même de l'année en cours.
        self::assertNull($tags['Zznouv Discret']);
    }

    public function testLesNouveautesNeProposentPasCeQueLeJoueurAdejaEtSontDixTireesParmiLesTrenteDeTete(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'dix@example.test');
        $annee = (int) date('Y');
        for ($i = 1; $i <= 40; ++$i) {
            $this->creerJeu(\sprintf('Zzdix %02d', $i), $annee, 2.0, 7.0, 2000 - $i);
        }
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE name = ?))',
            ['dix@example.test', 'Zzdix 01'],
        );

        $tirages = [];
        for ($essai = 0; $essai < 4; ++$essai) {
            $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);
            $noms = array_column(array_column($reco['recent'], 'game'), 'name');
            self::assertCount(10, $noms);
            self::assertNotContains('Zzdix 01', $noms);
            // Tirés parmi les trente plus votés (02 à 31 une fois « 01 » retiré), jamais plus loin.
            foreach ($noms as $nom) {
                self::assertLessThanOrEqual(31, (int) substr($nom, -2));
            }
            $tirages[] = $noms;
        }
        self::assertGreaterThan(1, \count(array_unique(array_map('json_encode', $tirages))));
    }

    public function testLesGoutsDeclaresDonnentUnProfil(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'gouts@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzgout Coop', $annee, 2.0, 7.8, 3000, familles: ['cooperatif']);
        $this->creerJeu('Zzgout Encheres', $annee, 2.0, 7.8, 3000, familles: ['duo']);

        $reponse = $this->call($client, 'PUT', '/api/user/taste', ['families' => ['cooperatif']], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['cooperatif'], $reponse['declaredFamilies']);

        $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);

        self::assertFalse($reco['coldStart']);
        self::assertSame(['cooperatif'], $reco['families']);
        self::assertSame(['cooperatif'], $reco['declared']);
        // Les goûts n'orientent plus les nouveautés : ils classent les décennies et les recommandations.
        $recents = array_column(array_column($reco['recent'], 'game'), 'name');
        sort($recents);
        self::assertSame(['Zzgout Coop', 'Zzgout Encheres'], $recents);
    }

    public function testLaDecouverteFaitRemonterLesNouveautesMemeNoyeesParLesClassiques(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'decouverte@example.test');
        $annee = (int) date('Y');
        for ($i = 1; $i <= 100; ++$i) {
            $this->creerJeu("Zzdec Classique $i", $annee - 15, 2.5, 8.5, 30000);
        }
        $this->creerJeu('Zzdec Nouveau', $annee - 1, 2.5, 7.6, 800);

        $reco = $this->call($client, 'GET', '/api/games/recommendation?scope=discover', token: $token)['items'];

        self::assertResponseIsSuccessful();
        $noms = array_column(array_column($reco, 'game'), 'name');
        self::assertContains('Zzdec Nouveau', $noms);
        $nouveau = array_values(array_filter($reco, static fn (array $r) => 'Zzdec Nouveau' === $r['game']['name']))[0];
        self::assertStringNotContainsString('Nouveauté', $nouveau['reason']);
    }

    public function testLesListesDeLAccueilChangentAChaqueChargement(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'hasard@example.test');
        $annee = (int) date('Y');
        for ($i = 1; $i <= 30; ++$i) {
            $this->creerJeu(\sprintf('Zzhasard %02d', $i), $annee - 3, 2.0, 7.0, 1000 + $i);
        }

        $tirages = [];
        for ($essai = 0; $essai < 4; ++$essai) {
            $table = $this->call($client, 'GET', '/api/games/home-tonight', token: $token);
            self::assertCount(10, $table['easy']);
            $tirages[] = array_column(array_column($table['easy'], 'game'), 'name');
        }

        // Dix jeux parmi les trente meilleurs, dans un ordre qui change : quatre tirages identiques ne se produisent pas.
        self::assertGreaterThan(1, \count(array_unique(array_map('json_encode', $tirages))));
        foreach ($tirages as $noms) {
            self::assertCount(10, array_unique($noms));
        }
    }

    public function testLaTableDuSoirProposeJeuxFacilesQuiLuiConviennent(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'table@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zztab Facile', $annee - 2, 1.8, 7.6, 5000);
        $this->creerJeu('Zztab Expert', $annee - 2, 3.8, 8.6, 5000);
        $this->creerJeu('Zztab Extension', $annee - 2, 1.8, 8.6, 5000, extension: true);
        $this->creerJeu('Zztab Duo', $annee - 2, 1.8, 8.0, 5000, joueursMax: 2);

        $table = $this->call($client, 'GET', '/api/games/home-tonight?players=4&maxTime=60', token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['Zztab Facile'], array_column(array_column($table['easy'], 'game'), 'name'));
        self::assertStringContainsString('Facile à aborder', $table['easy'][0]['reason']);
    }

    public function testLaDifficulteChoisieBorneLePoidsDesJeuxProposes(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'difficulte@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzdif Leger', $annee - 2, 1.5, 7.6, 5000);
        $this->creerJeu('Zzdif Moyen', $annee - 2, 2.6, 7.6, 5000);
        $this->creerJeu('Zzdif Costaud', $annee - 2, 3.8, 8.0, 5000);

        $noms = fn (string $niveau): array => array_column(array_column(
            $this->call($client, 'GET', '/api/games/home-tonight?difficulty='.$niveau, token: $token)['easy'],
            'game',
        ), 'name');

        self::assertSame(['Zzdif Leger'], $noms('light'));
        self::assertSame(['Zzdif Moyen'], $noms('medium'));
        self::assertSame(['Zzdif Costaud'], $noms('heavy'));
    }

    public function testLaDifficulteFiltreAussiLaPageRecommander(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'recodif@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzrd Leger', $annee - 2, 1.5, 7.6, 5000);
        $this->creerJeu('Zzrd Costaud', $annee - 2, 3.8, 8.0, 5000);
        $conn = static::getContainer()->get(Connection::class);
        foreach (['Zzrd Leger', 'Zzrd Costaud'] as $nom) {
            $conn->executeStatement(
                'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE name = ?))',
                ['recodif@example.test', $nom],
            );
        }

        foreach (['collection', 'discover'] as $perimetre) {
            $reco = $this->call($client, 'GET', '/api/games/recommendation?scope='.$perimetre.'&difficulty=heavy', token: $token)['items'];
            $noms = array_column(array_column($reco, 'game'), 'name');
            self::assertNotContains('Zzrd Leger', $noms, $perimetre);
        }
        $collection = $this->call($client, 'GET', '/api/games/recommendation?difficulty=heavy', token: $token)['items'];
        self::assertSame(['Zzrd Costaud'], array_column(array_column($collection, 'game'), 'name'));
    }

    public function testChaqueEpoqueProposeDixJeux(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'epoques@example.test');
        for ($i = 1; $i <= 35; ++$i) {
            $this->creerJeu(\sprintf('Zzepo %02d', $i), 2012, 2.0, 7.0 + $i / 100, 2000 + $i, ['familial']);
        }
        // Sans profil, l'accueil est en démarrage à froid et n'a pas d'époques : un goût déclaré suffit.
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['familial']], $token);

        $reco = $this->call($client, 'GET', '/api/games/home-reco', token: $token);

        self::assertCount(10, $reco['byDecade']['2010s']);
        foreach ($reco['byDecade'] as $liste) {
            self::assertLessThanOrEqual(10, \count($liste));
        }
    }

    public function testLaRecommandationSePagineParSoixante(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'pages@example.test');
        $annee = (int) date('Y');
        for ($i = 1; $i <= 130; ++$i) {
            $this->creerJeu(\sprintf('Zzpage %03d', $i), $annee - 5, 2.0, 7.0 + $i / 100, 1000 + $i);
        }

        $un = $this->call($client, 'GET', '/api/games/recommendation?scope=discover', token: $token);
        $deux = $this->call($client, 'GET', '/api/games/recommendation?scope=discover&page=2', token: $token);
        $trois = $this->call($client, 'GET', '/api/games/recommendation?scope=discover&page=3', token: $token);

        self::assertGreaterThanOrEqual(130, $un['total']);
        self::assertCount(60, $un['items']);
        self::assertCount(60, $deux['items']);
        self::assertSame(2, $deux['page']);
        self::assertGreaterThanOrEqual(10, \count($trois['items']));
        $ids = array_merge(...array_map(static fn (array $p) => array_column(array_column($p['items'], 'game'), 'id'), [$un, $deux, $trois]));
        self::assertSame($ids, array_values(array_unique($ids)), 'une même fiche ne revient pas d\'une page à l\'autre');
    }

    public function testLAccueilSaitSiLeJoueurAUnHistorique(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'histo@example.test');
        $this->creerJeu('Zzhis Jeu', (int) date('Y') - 4, 2.0, 7.5, 3000);

        $avant = $this->call($client, 'GET', '/api/games/home-reco', token: $token);
        self::assertFalse($avant['hasHistory']);

        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE name = ?))',
            ['histo@example.test', 'Zzhis Jeu'],
        );

        $apres = $this->call($client, 'GET', '/api/games/home-reco', token: $token);
        self::assertTrue($apres['hasHistory']);
    }

    public function testUnJeuAvecUnePartieCompteCommeDejaJoueDansLaLudotheque(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'joue@example.test');
        $this->creerJeu('Zzjoue Jeu', (int) date('Y') - 4, 2.0, 7.5, 3000);
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE name = ?))',
            ['joue@example.test', 'Zzjoue Jeu'],
        );

        $avant = $this->call($client, 'GET', '/api/library?played=1', token: $token);
        $nonJoue = $this->call($client, 'GET', '/api/library?played=0', token: $token);
        self::assertSame(0, $avant['total']);
        self::assertSame(1, $nonJoue['total']);

        $this->partie('Zzjoue Jeu', 'joue@example.test');

        $apres = $this->call($client, 'GET', '/api/library?played=1', token: $token);
        $nonJoueApres = $this->call($client, 'GET', '/api/library?played=0', token: $token);
        self::assertSame(1, $apres['total']);
        self::assertSame(['Zzjoue Jeu'], array_column($apres['games'], 'name'));
        self::assertSame(0, $nonJoueApres['total']);
    }

    public function testChaquePageNeContientQueDesFichesDuMemeType(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'types@example.test');
        $annee = (int) date('Y');
        for ($i = 1; $i <= 70; ++$i) {
            $this->creerJeu(\sprintf('Zztyp Base %02d', $i), $annee - 5, 2.0, 7.0 + $i / 100, 1000 + $i);
        }
        for ($i = 1; $i <= 8; ++$i) {
            $this->creerJeu(\sprintf('Zztyp Ext %02d', $i), $annee - 5, 2.0, 8.0, 1000 + $i, extension: true);
        }

        $base = $this->call($client, 'GET', '/api/games/recommendation?scope=discover', token: $token);
        $ext = $this->call($client, 'GET', '/api/games/recommendation?scope=discover&type=expansion', token: $token);

        self::assertCount(60, $base['items']);
        self::assertSame([false], array_values(array_unique(array_column(array_column($base['items'], 'game'), 'isExpansion'))));
        self::assertCount(8, $ext['items']);
        self::assertSame([true], array_values(array_unique(array_column(array_column($ext['items'], 'game'), 'isExpansion'))));
        self::assertSame(['base' => $base['totals']['base'], 'expansion' => 8], ['base' => $ext['totals']['base'], 'expansion' => $ext['totals']['expansion']]);
        self::assertGreaterThanOrEqual(70, $base['total']);
    }

    public function testLePerimetreLudothequeNeGardeQueLesJeuxDeLAssociationEtDesMembres(): void
    {
        $client = static::createClient();
        $moi = $this->register($client, 'perimetre@example.test');
        $this->register($client, 'voisin@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzper Asso', $annee, 1.8, 7.6, 5000);
        $this->creerJeu('Zzper Voisin', $annee, 1.8, 7.6, 5000);
        $this->creerJeu('Zzper Le Mien', $annee, 1.8, 7.6, 5000);
        $this->creerJeu('Zzper Hors', $annee, 1.8, 7.6, 5000);
        $this->creerJeu('Zzper Modeste', $annee, 1.8, 5.0, 10);
        $conn = static::getContainer()->get(Connection::class);
        foreach (['Zzper Asso', 'Zzper Modeste'] as $jeu) {
            $conn->executeStatement('INSERT INTO association_game (game_id) SELECT id FROM game WHERE bgg_id = ?', ['zz'.md5($jeu)]);
        }
        foreach ([['Zzper Voisin', 'voisin@example.test'], ['Zzper Le Mien', 'perimetre@example.test']] as [$jeu, $email]) {
            $conn->executeStatement(
                'INSERT INTO user_game (user_id, game_id) VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE bgg_id = ?))',
                [$email, 'zz'.md5($jeu)],
            );
        }

        $table = $this->call($client, 'GET', '/api/games/home-tonight?scope=library', token: $moi);
        $noms = array_column(array_column($table['easy'], 'game'), 'name');
        sort($noms);
        // Aucun seuil de note ni de votes en ludothèque : « Modeste » (5/10, 10 votes) est proposé.
        self::assertSame(['Zzper Asso', 'Zzper Le Mien', 'Zzper Modeste', 'Zzper Voisin'], $noms);

        $oublies = $this->call($client, 'GET', '/api/games/forgotten?scope=library', token: $moi);
        $noms = array_column(array_column($oublies, 'game'), 'name');
        sort($noms);
        self::assertSame(['Zzper Asso', 'Zzper Le Mien', 'Zzper Modeste', 'Zzper Voisin'], $noms);

        $liste = $this->call($client, 'GET', '/api/games/recommendation?scope=library', token: $moi)['items'];
        $noms = array_column(array_column($liste, 'game'), 'name');
        sort($noms);
        self::assertSame(['Zzper Asso', 'Zzper Le Mien', 'Zzper Modeste', 'Zzper Voisin'], $noms);

        // Les nouveautés BGG ne dépendent pas du périmètre, mais jamais ce que j'ai déjà ; « Modeste » (5/10, 10 votes) est écartée.
        $reco = $this->call($client, 'GET', '/api/games/home-reco?scope=library', token: $moi);
        $noms = array_column(array_column($reco['recent'], 'game'), 'name');
        sort($noms);
        self::assertSame(['Zzper Asso', 'Zzper Hors', 'Zzper Voisin'], $noms);
    }

    public function testLesJeuxDesAutresMembresNeSortentQuAPartirDeDeuxJoueurs(): void
    {
        $client = static::createClient();
        $moi = $this->register($client, 'moi@example.test');
        $this->register($client, 'autre1@example.test');
        $this->register($client, 'autre2@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzpop Partage', $annee - 3, 2.0, 7.0, 500);
        $this->creerJeu('Zzpop Solitaire', $annee - 3, 2.0, 7.0, 500);
        $this->creerJeu('Zzpop Le Mien', $annee - 3, 2.0, 7.0, 500);

        // Deux autres membres ont joué « Partage » ; un seul a joué « Solitaire » ; seul moi ai joué « Le Mien ».
        $this->partie('Zzpop Partage', 'autre1@example.test');
        $this->partie('Zzpop Partage', 'autre2@example.test');
        $this->partie('Zzpop Solitaire', 'autre1@example.test');
        $this->partie('Zzpop Solitaire', 'autre1@example.test');
        $this->partie('Zzpop Le Mien', 'moi@example.test');
        $this->partie('Zzpop Le Mien', 'autre1@example.test');

        $table = $this->call($client, 'GET', '/api/games/home-tonight', token: $moi);

        self::assertSame(['Zzpop Partage'], array_column(array_column($table['popular'], 'game'), 'name'));
        self::assertSame('Joué par 2 membres cette année', $table['popular'][0]['reason']);
        self::assertArrayNotHasKey('players', $table['popular'][0]);
    }

    public function testLaTableDuSoirExigeUneSession(): void
    {
        $client = static::createClient();

        $this->call($client, 'GET', '/api/games/home-tonight');

        self::assertResponseStatusCodeSame(401);
    }

    public function testLesGoutsDeclaresPassentDevantLHistoriqueEtLeCompletent(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'melange@example.test');
        $annee = (int) date('Y');
        $this->creerJeu('Zzmel Possede', $annee - 8, 2.0, 8.0, 3000, familles: ['duo', 'paquet']);
        static::getContainer()->get(Connection::class)->executeStatement(
            'INSERT INTO user_game (user_id, game_id, bgg_user_rating)
             VALUES ((SELECT id FROM app_user WHERE email = ?), (SELECT id FROM game WHERE bgg_id = ?), 8)',
            ['melange@example.test', 'zz'.md5('Zzmel Possede')],
        );

        $sans = $this->call($client, 'GET', '/api/games/home-reco', token: $token);
        self::assertEqualsCanonicalizing(['duo', 'paquet'], $sans['families']);

        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['cooperatif']], $token);
        $avec = $this->call($client, 'GET', '/api/games/home-reco', token: $token);

        self::assertSame('cooperatif', $avec['families'][0]);
        self::assertEqualsCanonicalizing(['cooperatif', 'duo', 'paquet'], $avec['families']);
    }

    public function testLaTableChoisieEstEnregistreeEtRenduePourLAccueil(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'tablesave@example.test');

        self::assertNull($this->call($client, 'GET', '/api/games/home-reco', token: $token)['table']);

        $reponse = $this->call($client, 'PUT', '/api/user/table', ['players' => 6, 'maxTime' => 90], $token);
        self::assertResponseIsSuccessful();
        self::assertSame(['players' => 6, 'maxTime' => 90], $reponse['table']);

        self::assertSame(['players' => 6, 'maxTime' => 90], $this->call($client, 'GET', '/api/games/home-reco', token: $token)['table']);
        self::assertSame(['players' => 6, 'maxTime' => 90], $this->call($client, 'GET', '/api/user/preferences', token: $token)['table']);
    }

    public function testLaTableEnregistreeSurvitAuRecalculEtAuxGouts(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'tablekeep@example.test');
        $this->call($client, 'PUT', '/api/user/table', ['players' => 3, 'maxTime' => 30], $token);

        $this->call($client, 'POST', '/api/user/preferences/recompute', token: $token);
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']], $token);

        $prefs = $this->call($client, 'GET', '/api/user/preferences', token: $token);
        self::assertSame(['players' => 3, 'maxTime' => 30], $prefs['table']);
        self::assertSame(['duo'], $prefs['declaredFamilies']);
    }

    public function testLExportDesDonneesInclutLesGoutsEtLaTable(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'exportgouts@example.test');
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['cooperatif']], $token);
        $this->call($client, 'PUT', '/api/user/table', ['players' => 5, 'maxTime' => 45], $token);

        $export = $this->call($client, 'GET', '/api/user/export', token: $token);

        self::assertSame('["cooperatif"]', $export['preferences']['declaredFamilies']);
        self::assertSame(5, $export['preferences']['tablePlayers']);
        self::assertSame(45, $export['preferences']['tableMaxTime']);
    }

    public function testLaTableRefuseLesValeursInvalides(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'tablebad@example.test');

        foreach ([
            ['players' => 0, 'maxTime' => 60],
            ['players' => 9, 'maxTime' => 60],
            ['players' => '4', 'maxTime' => 60],
            ['players' => 4, 'maxTime' => 10],
            ['players' => 4, 'maxTime' => 250],
            ['players' => 4, 'maxTime' => 50],
            ['players' => 4],
            [],
        ] as $corps) {
            $this->call($client, 'PUT', '/api/user/table', $corps, $token);
            self::assertResponseStatusCodeSame(400);
        }

        $this->call($client, 'PUT', '/api/user/table', ['players' => 4, 'maxTime' => 60]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testLeRecalculDesPreferencesGardeLesGoutsDeclares(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'recalcul@example.test');
        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo', 'rapide']], $token);

        $this->call($client, 'POST', '/api/user/preferences/recompute', token: $token);
        $prefs = $this->call($client, 'GET', '/api/user/preferences', token: $token);

        self::assertSame(['duo', 'rapide'], $prefs['declaredFamilies']);
    }

    public function testLeQuestionnaireRefuseLesValeursInvalides(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'invalide@example.test');

        foreach ([
            ['families' => ['inconnue']],
            ['families' => ['enfants', 'cooperatif', 'duo', 'enquete', 'ambiance', 'rapide', 'familial']],
            ['families' => ['worker_placement']],
            ['families' => ['ouvriers']],
            ['families' => 'duo'],
            [],
        ] as $corps) {
            $this->call($client, 'PUT', '/api/user/taste', $corps, $token);
            self::assertResponseStatusCodeSame(400);
        }
    }

    public function testLeQuestionnaireExigeUneSession(): void
    {
        $client = static::createClient();

        $this->call($client, 'PUT', '/api/user/taste', ['families' => ['duo']]);

        self::assertResponseStatusCodeSame(401);
    }

    /** @param string[] $familles */
    private function creerJeu(string $nom, int $annee, float $complexite, float $note, int $votes, array $familles = [], bool $extension = false, int $joueursMax = 4, bool $decouvert = false): void
    {
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, rating_bgg, users_rated, is_expansion, action_verbs, audience_families, created_at, discovered_at)
             VALUES (?, ?, 2, ?, 45, ?, '[]', '[\"Dice Rolling\"]', ?, ?, ?, ?, ?, ?, NOW(), ".($decouvert ? 'NOW()' : 'NULL').')',
            [
                'zz'.md5($nom), $nom, $joueursMax, $complexite, $annee, $note, $votes,
                $extension ? 't' : 'f',
                json_encode(array_values(array_filter($familles, static fn (string $k): bool => !AudienceFamilies::isKey($k)))),
                json_encode(array_values(array_filter($familles, static fn (string $k): bool => AudienceFamilies::isKey($k)))),
            ],
        );
    }

    private function partie(string $jeu, string $email): void
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            'INSERT INTO game_session (game_id, players_count, played_at, user_id)
             VALUES ((SELECT id FROM game WHERE bgg_id = ?), 3, NOW() - INTERVAL \'10 days\', (SELECT id FROM app_user WHERE email = ?))',
            ['zz'.md5($jeu), $email],
        );
    }
}
