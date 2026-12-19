<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F24 : recommandation de groupe. */
final class GroupRecommendationTest extends ApiTestCase
{
    private const URL = '/api/games/group-recommendation';

    private int $prochain = 0;

    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /**
     * @param list<string> $familles
     */
    private function jeu(array $familles = [], bool $asso = false, int $duree = 45, bool $extension = false, float $note = 7.0, int $max = 10): int
    {
        // Identifiants reconnaissables : le test des journaux les y cherche.
        $id = 987650000 + ++$this->prochain;
        $this->conn()->executeStatement(
            "INSERT INTO game (id, bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, rating_bgg, created_at)
             VALUES (?, ?, ?, 1, ?, ?, 2.0, '[]', '[]', ?, '[]', ?, '[]', ?, NOW())",
            [$id, 'zg'.$id, "Zzgroupe $id", $max, $duree, $extension ? 'true' : 'false', json_encode($familles), $note],
        );
        if ($asso) {
            $this->conn()->executeStatement('INSERT INTO association_game (game_id) VALUES (?)', [$id]);
        }

        return $id;
    }

    /** Un jeu présent dans la ludothèque commune (par l'association). */
    private function proposable(string $famille, float $note = 7.0, int $duree = 45): int
    {
        return $this->jeu([$famille], asso: true, duree: $duree, note: $note);
    }

    private function uid(string $email): int
    {
        return (int) $this->conn()->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
    }

    /**
     * @param list<list<int>>      $guests
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function groupe(KernelBrowser $client, ?string $token, array $guests, array $extra = []): array
    {
        return $this->call($client, 'POST', self::URL, ['guests' => array_map(static fn (array $ids): array => ['gameIds' => $ids], $guests)] + $extra, $token);
    }

    /** @return list<int> les identifiants des jeux de ce test, dans l'ordre rendu */
    private function ids(array $reponse): array
    {
        return array_values(array_filter(
            array_map(static fn (array $i): int => $i['game']['id'], $reponse['items']),
            static fn (int $id): bool => $id > 987650000,
        ));
    }

    // F24-S01
    public function testDeuxInvitesSansLesJeuxEcartesOuJouesParLeMembre(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g1@example.test');
        $aime = $this->jeu(['cooperatif']);
        $libre = $this->proposable('cooperatif');
        $envie = $this->proposable('cooperatif');
        $ecartes = [];
        $uid = $this->uid('g1@example.test');
        foreach (['not_interested', 'played_liked', 'want_to_play', 'played_meh'] as $verdict) {
            $id = 'want_to_play' === $verdict ? $envie : $this->proposable('cooperatif');
            if ('played_meh' === $verdict) {
                $bof = $id;
            }
            $this->conn()->executeStatement("INSERT INTO game_feedback (user_id, game_id, verdict, source, created_at) VALUES (?, ?, ?, 'user', NOW())", [$uid, $id, $verdict]);
            if (!\in_array($verdict, ['want_to_play', 'played_meh'], true)) {
                $ecartes[] = $id;
            }
        }
        $joue = $this->proposable('cooperatif');
        $this->conn()->executeStatement('INSERT INTO game_session (user_id, game_id, players_count, played_at) VALUES (?, ?, 3, NOW())', [$uid, $joue]);
        for ($i = 0; $i < 25; ++$i) {
            $this->proposable('duo');
        }

        $reponse = $this->groupe($client, $token, [[$aime], [$aime]]);

        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThan(20, \count($reponse['items']));
        $ids = $this->ids($reponse);
        self::assertContains($libre, $ids);
        self::assertContains($envie, $ids);
        self::assertContains($bof, $ids);
        self::assertSame([], array_intersect($ids, [...$ecartes, $joue]));
    }

    // Un invité aux goûts inconnus compte comme joueur, mais ne pèse pas sur le classement ni sur « Plaît à tout le monde »
    public function testInviteAuxGoutsInconnus(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g1b@example.test');
        $coop = $this->jeu(['cooperatif']);
        $this->proposable('cooperatif');

        $reponse = $this->groupe($client, $token, [[$coop], []]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $reponse['players']);
        self::assertNotEmpty($reponse['items']);
        foreach ($reponse['items'] as $item) {
            self::assertFalse($item['everyone']);
        }

        $this->groupe($client, $token, [[], []]);
        self::assertResponseStatusCodeSame(200);
    }

    // F24-S02 et « Plaît à tout le monde » : seulement si le minimum atteint 50
    public function testJeuxCooperatifsEnTeteEtPlaitATous(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g2@example.test');
        $coop = $this->jeu(['cooperatif']);
        $duo = $this->jeu(['duo']);
        $autre = $this->proposable('strategie', 8.9);
        $voulu = $this->proposable('cooperatif', 6.0);

        $reponse = $this->groupe($client, $token, [[$coop], [$coop]]);
        self::assertSame([$voulu, $autre], $this->ids($reponse));
        self::assertTrue($reponse['items'][0]['everyone']);
        self::assertFalse($reponse['items'][1]['everyone']);

        // Un invité n'aime que le duo : plus aucun de ces jeux ne plaît à tout le monde.
        $reponse = $this->groupe($client, $token, [[$coop], [$duo]]);
        self::assertSame([false, false], array_column($reponse['items'], 'everyone'));

        // Une clé sur quatre (25) ne suffit pas, une sur deux (50) suffit.
        $reponse = $this->groupe($client, $token, [[$this->jeu(['cooperatif', 'duo', 'enquete', 'ambiance'])]]);
        self::assertSame([false, false], array_column($reponse['items'], 'everyone'));
        $reponse = $this->groupe($client, $token, [[$this->jeu(['cooperatif', 'duo'])]]);
        self::assertTrue($reponse['items'][array_search($voulu, $this->ids($reponse), true)]['everyone']);
    }

    // F24-S03
    public function testAucuneEcritureNiInviteDansLesJournaux(): void
    {
        // En test, `debug` est coupé : on l'active pour que le journal SQL de Doctrine existe, comme en développement.
        $client = static::createClient(['debug' => true]);
        // Le noyau en mode debug a ses propres compteurs de limitation : le setUp ne vide pas ceux-là.
        static::getContainer()->get('cache.rate_limiter')->clear();
        $token = $this->register($client, 'g3@example.test');
        $aime = $this->jeu(['cooperatif']);
        $second = $this->jeu(['duo']);
        $this->proposable('cooperatif');

        $compter = function (): array {
            $lignes = [];
            foreach ($this->conn()->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1") as $table) {
                $lignes[$table] = (int) $this->conn()->fetchOne('SELECT COUNT(*) FROM "'.$table.'"');
            }

            return $lignes;
        };

        $client->disableReboot();
        $avant = $compter();
        $journal = new TestHandler(Level::Debug);
        foreach (['monolog.logger', 'monolog.logger.doctrine', 'monolog.logger.request'] as $service) {
            static::getContainer()->get($service)->pushHandler($journal);
        }

        $this->groupe($client, $token, [[$aime], [$second]]);
        self::assertResponseStatusCodeSame(200);
        $this->groupe($client, $token, [[$aime, 987659999]]);
        self::assertResponseStatusCodeSame(422);

        $ecrit = implode("\n", array_map(static fn ($r): string => $r->message.' '.var_export($r->context, true), $journal->getRecords()));
        self::assertStringContainsString('association_game', $ecrit, 'le journal SQL est bien capté');
        foreach ([$aime, $second, 987659999] as $id) {
            self::assertStringNotContainsString((string) $id, $ecrit);
        }
        self::assertSame($avant, $compter());
    }

    // F24-S04
    public function testBornesInvitesEtJeux(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g4@example.test');
        $jeux = [];
        for ($i = 0; $i < 7; ++$i) {
            $jeux[] = $this->jeu(['duo']);
        }

        foreach ([[[$jeux[0]]], array_fill(0, 8, [$jeux[0]]), [\array_slice($jeux, 0, 6)]] as $acceptes) {
            $this->groupe($client, $token, $acceptes);
            self::assertResponseStatusCodeSame(200);
        }
        foreach ([[], array_fill(0, 9, [$jeux[0]]), [$jeux]] as $refuses) {
            $this->groupe($client, $token, $refuses);
            self::assertResponseStatusCodeSame(422);
        }
    }

    // F24-S05
    public function testIdentifiantInconnuExtensionDoublonEtContexteInvalide(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g5@example.test');
        $jeu = $this->jeu(['duo']);
        $extension = $this->jeu(['duo'], extension: true);

        foreach ([[[987659999]], [[$extension]], [[$jeu, $jeu]], [[$jeu], [0]], [[99999999999]]] as $refuses) {
            $this->groupe($client, $token, $refuses);
            self::assertResponseStatusCodeSame(422);
        }
        foreach ([['players' => 0], ['maxTime' => 'long'], ['scope' => 'tout']] as $extra) {
            $this->groupe($client, $token, [[$jeu]], $extra);
            self::assertResponseStatusCodeSame(422);
        }
        $this->call($client, 'POST', self::URL, ['guests' => 'tous'], $token);
        self::assertResponseStatusCodeSame(422);
    }

    // F24-S06
    public function testMembreSansProfilEtInviteVide(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g6@example.test');
        $coop = $this->jeu(['cooperatif']);
        $sansFamille = $this->jeu();
        $autre = $this->proposable('duo', 9.0);
        $voulu = $this->proposable('cooperatif', 6.0);

        $reponse = $this->groupe($client, $token, [[$coop], [$sansFamille]]);

        self::assertSame([$voulu, $autre], $this->ids($reponse));
        // Un invité sans profil exploitable est inconnu : jamais « Plaît à tout le monde ».
        self::assertFalse($reponse['items'][0]['everyone']);

        // Que des profils vides : des jeux quand même, sans étiquette.
        $reponse = $this->groupe($client, $token, [[$sansFamille]]);
        self::assertCount(2, $this->ids($reponse));
        self::assertSame([false, false], array_column($reponse['items'], 'everyone'));
    }

    // F24-S07
    public function testAssociationPuisLudothequeDuMembreAScoreProche(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g7@example.test');
        $coop = $this->jeu(['cooperatif']);
        $this->register($client, 'g7-autre@example.test');

        $horsAsso = $this->jeu(['cooperatif'], note: 9.0);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$this->uid('g7-autre@example.test'), $horsAsso]);
        $aMoi = $this->jeu(['cooperatif'], note: 6.0);
        $this->conn()->executeStatement("INSERT INTO user_game (user_id, game_id, origin) VALUES (?, ?, 'manual')", [$this->uid('g7@example.test'), $aMoi]);
        $asso = $this->proposable('cooperatif', 5.0);

        self::assertSame([$asso, $aMoi, $horsAsso], $this->ids($this->groupe($client, $token, [[$coop]])));
    }

    // Périmètres et types de fiche : ma ludothèque, l'association, le catalogue ; jeux de base et extensions
    public function testPerimetresEtExtensions(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g8b@example.test');
        $aime = $this->jeu(['cooperatif']);
        $maison = $this->jeu(['cooperatif']);
        $asso = $this->jeu(['cooperatif'], asso: true);
        $ext = $this->jeu(['cooperatif'], extension: true);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$this->uid('g8b@example.test'), $maison]);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$this->uid('g8b@example.test'), $ext]);
        $this->conn()->executeStatement('INSERT INTO game_session (user_id, game_id, players_count, played_at) VALUES (?, ?, 2, NOW())', [$this->uid('g8b@example.test'), $maison]);

        $collection = $this->groupe($client, $token, [[$aime]], ['scope' => 'collection']);

        self::assertResponseStatusCodeSame(200);
        // Dans sa ludothèque, un jeu déjà joué reste proposé ; les extensions viennent à part.
        self::assertSame([$maison], $this->ids($collection));
        self::assertSame([$ext], array_values(array_filter(array_map(static fn (array $i): int => $i['game']['id'], $collection['expansions']), static fn (int $id): bool => $id > 987650000)));
        self::assertSame(['base' => 1, 'expansion' => 1], $collection['totals']);

        $association = $this->groupe($client, $token, [[$aime]], ['scope' => 'library']);
        self::assertContains($asso, $this->ids($association));
        self::assertNotContains($maison, $this->ids($association));
    }

    // Fusion avec « À quoi on joue » : mêmes filtres (genres, poids, âge, mode), valeurs invalides ignorées
    public function testFiltresDeLaPageFusionnee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g8c@example.test');
        $aime = $this->jeu(['cooperatif']);
        $duo = $this->proposable('duo');
        $coop = $this->proposable('cooperatif');
        $strategie = $this->proposable('strategie');

        $reponse = $this->groupe($client, $token, [[$aime]], ['filters' => ['families' => ['duo']]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([$duo], $this->ids($reponse));

        $reponse = $this->groupe($client, $token, [[$aime]], ['filters' => ['families' => ['duo', 'strategie', 'inconnue', 5], 'weight' => 'inconnu', 'age' => 'x', 'coop' => 'oui']]);
        self::assertSame([$duo, $strategie], $this->ids($reponse));

        $reponse = $this->groupe($client, $token, [[$aime]], ['filters' => ['weight' => 'heavy']]);
        // Poids connu (2.0) : écarté par « costaud », les jeux de ce test valent 2.0.
        self::assertSame([], $this->ids($reponse));
        self::assertNotContains($coop, $this->ids($reponse));
    }

    // F24-S08
    public function testReponseSansScoreNiNomNiPossesseur(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g8@example.test');
        $coop = $this->jeu(['cooperatif']);
        $this->register($client, 'g8-possesseur@example.test');
        $jeu = $this->jeu(['cooperatif']);
        $this->conn()->executeStatement('INSERT INTO user_game (user_id, game_id) VALUES (?, ?)', [$this->uid('g8-possesseur@example.test'), $jeu]);

        $reponse = $this->groupe($client, $token, [[$coop]]);

        self::assertSame(['items', 'expansions', 'totals', 'players'], array_keys($reponse));
        self::assertSame(['game', 'fit', 'everyone', 'feedback'], array_keys($reponse['items'][0]));
        $brut = (string) $client->getResponse()->getContent();
        foreach (['possesseur', '"score"', '"owner', '"similarity"'] as $interdit) {
            self::assertStringNotContainsString($interdit, $brut);
        }
    }

    // F24-S09
    public function testCentQuatreVingtUnAppels(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g9@example.test');

        for ($i = 0; $i < 180; ++$i) {
            $this->groupe($client, $token, []);
            self::assertResponseStatusCodeSame(422);
        }
        $this->groupe($client, $token, []);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    // F24-S10
    public function testAnonyme(): void
    {
        $client = static::createClient();
        $this->groupe($client, null, [[1]]);
        self::assertResponseStatusCodeSame(401);
    }

    // F24-S11
    public function testJoueursParDefautEtDureeMaximale(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'g11@example.test');
        $aime = $this->jeu(['duo']);
        $court = $this->jeu(['duo'], asso: true, duree: 30, max: 3);
        $long = $this->jeu(['duo'], asso: true, duree: 120, max: 3);
        $deux = $this->jeu(['duo'], asso: true, duree: 30, max: 2);
        $this->conn()->executeStatement("UPDATE game SET best_players = '[3]' WHERE id = ?", [$court]);

        $reponse = $this->groupe($client, $token, [[$aime], [$aime]]);
        self::assertSame(3, $reponse['players']);
        self::assertEqualsCanonicalizing([$court, $long], $this->ids($reponse));
        self::assertContains('Idéal à 3', array_column($reponse['items'], 'fit'));

        self::assertSame([$court], $this->ids($this->groupe($client, $token, [[$aime], [$aime]], ['maxTime' => 60])));
        self::assertContains($deux, $this->ids($this->groupe($client, $token, [[$aime], [$aime]], ['players' => 2])));
    }
}
