<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** F17 : affichage de la vidéo sur la fiche et file d'arbitrage admin. Aucun appel réel à YouTube. */
final class VideosDisplayTest extends ApiTestCase
{
    // La file est servie par lots : 1 851 vidéos en attente dépassaient le délai du serveur (réponse HTML, JSON illisible)
    public function testLaFileEnAttenteEstServieParLots(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        for ($i = 0; $i < 35; ++$i) {
            $this->video("zd-lot-$i", "Ludochrono - Zzd Lot $i");
        }

        $file = $this->call($client, 'GET', '/api/admin/videos', token: $admin);

        self::assertResponseIsSuccessful();
        self::assertCount(30, $file['pending']);
        self::assertGreaterThanOrEqual(35, $file['pendingTotal']);
    }

    // La recherche filtre la file sans tenir compte des accents ni de la casse, et le total suit le filtre
    public function testLaRechercheFiltreLaFile(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $this->video('zd-rech-1', 'Ludochrono - Zzq Épée Magique');
        $this->video('zd-rech-2', 'Ludochrono - Zzq Autre Jeu');

        $file = $this->call($client, 'GET', '/api/admin/videos?q='.rawurlencode('zzq EPEE'), token: $admin);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $file['pendingTotal']);
        self::assertSame('Ludochrono - Zzq Épée Magique', $file['pending'][0]['title']);
        self::assertArrayHasKey('autoTotal', $file);
    }

    // Défilement : `offset` donne le lot suivant, l'onglet `auto` porte les mêmes infos de jeu, `totals` ne lit aucune liste
    public function testLaFileSeLitParLotsEtParOnglet(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzo Onglet');
        $this->video('zd-ong-auto', 'Ludochrono - Zzo Onglet', 'auto', $jeu);
        for ($i = 0; $i < 32; ++$i) {
            $this->video(\sprintf('zd-ong-%02d', $i), "Ludochrono - Zzo Lot $i");
        }
        $q = rawurlencode('zzo');

        $premier = $this->call($client, 'GET', "/api/admin/videos?q=$q&tab=pending&offset=0", token: $admin);
        $suite = $this->call($client, 'GET', "/api/admin/videos?q=$q&tab=pending&offset=30", token: $admin);
        $auto = $this->call($client, 'GET', "/api/admin/videos?q=$q&tab=auto", token: $admin);
        $totaux = $this->call($client, 'GET', "/api/admin/videos?q=$q&tab=totals", token: $admin);

        self::assertCount(30, $premier['pending']);
        self::assertSame([], $premier['auto']);
        self::assertCount(2, $suite['pending']);
        self::assertSame(32, $premier['pendingTotal']);
        self::assertCount(1, $auto['auto']);
        self::assertSame([], $auto['pending']);
        foreach (['bggId', 'imageUrl', 'year', 'publisher'] as $cle) {
            self::assertArrayHasKey($cle, $auto['auto'][0]['game']);
        }
        self::assertSame([[], [], 32, 1], [$totaux['pending'], $totaux['auto'], $totaux['pendingTotal'], $totaux['autoTotal']]);
    }

    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function admin(KernelBrowser $client, string $email = 'admin-videos@example.test'): string
    {
        $token = $this->register($client, $email);
        $this->conn()->executeStatement('UPDATE app_user SET is_admin = TRUE WHERE email = ?', [$email]);

        return $token;
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[\"Dice Rolling\"]', ?, '[]', '[]', '[]', NOW())",
            ['zd'.md5($nom.random_int(0, \PHP_INT_MAX)), $nom, $extension ? 'true' : 'false'],
        );

        return (int) $this->conn()->lastInsertId();
    }

    private function video(string $youtubeId, string $title, string $status = 'pending', ?int $gameId = null, bool $available = true): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO rule_video (youtube_id, title, published_at, game_id, match_status, available, fetched_at)
             VALUES (?, ?, '2026-01-10 10:00:00', ?, ?, ?, NOW())",
            [$youtubeId, $title, $gameId, $status, $available ? 'true' : 'false'],
        );

        return (int) $this->conn()->lastInsertId();
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        return $this->conn()->fetchAssociative('SELECT * FROM rule_video WHERE id = ?', [$id]) ?: [];
    }

    private function attachees(int $gameId): int
    {
        return (int) $this->conn()->fetchOne("SELECT COUNT(*) FROM rule_video WHERE game_id = ? AND match_status IN ('auto', 'manual')", [$gameId]);
    }

    // F17-S01 : un jeu avec vidéo expose ruleVideo {youtubeId, title} (le bouton en découle côté UI)
    public function testLaFicheExposeLaVideo(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'membre-video1@example.test');
        $id = $this->jeu('Zzd Nominal');
        $this->video('zd-s01', 'Ludochrono - Zzd Nominal', 'auto', $id);

        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $token);

        self::assertSame(['youtubeId' => 'zd-s01', 'title' => 'Ludochrono - Zzd Nominal'], $fiche['ruleVideo']);
    }

    // F17-S04 : jeu sans vidéo, vidéo indisponible, détachée ou en attente : ruleVideo est null
    public function testSansVideoOuIndisponibleRuleVideoEstNull(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'membre-video4@example.test');
        $sans = $this->jeu('Zzd Sans video');
        $indispo = $this->jeu('Zzd Indisponible');
        $this->video('zd-s04a', 'Ludochrono - Zzd Indisponible', 'auto', $indispo, false);
        $detache = $this->jeu('Zzd Detachee');
        $this->video('zd-s04b', 'Ludochrono - Zzd Detachee', 'detached', $detache);

        foreach ([$sans, $indispo, $detache] as $id) {
            $fiche = $this->call($client, 'GET', "/api/games/$id", token: $token);
            self::assertArrayHasKey('ruleVideo', $fiche);
            self::assertNull($fiche['ruleVideo']);
        }
    }

    // F17-S05 : un membre reçoit 403 sur la file et sur chaque geste, l'anonyme 401 (filet aussi dans AdminRoutesGuardTest)
    public function testUnMembreNAPasAccesALaFile(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'membre-video5@example.test');
        $id = $this->video('zd-s05', 'Ludochrono - Zzd Droits');

        $this->call($client, 'GET', '/api/admin/videos', token: $membre);
        self::assertResponseStatusCodeSame(403);
        $this->call($client, 'POST', "/api/admin/videos/$id/attach", ['gameId' => 1], $membre);
        self::assertResponseStatusCodeSame(403);
        $this->call($client, 'POST', "/api/admin/videos/$id/ignore", token: $membre);
        self::assertResponseStatusCodeSame(403);
        $this->call($client, 'POST', "/api/admin/videos/$id/detach", token: $membre);
        self::assertResponseStatusCodeSame(403);
        $this->call($client, 'GET', '/api/admin/videos');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('pending', $this->row($id)['match_status']);
    }

    // Une vidéo peut expliquer plusieurs jeux : chaque fiche l'expose, la file manuelle les liste, chaque lien se retire seul
    public function testUneVideoPeutServirPlusieursJeux(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $a = $this->jeu('Zzd Multi A');
        $b = $this->jeu('Zzd Multi B');
        $video = $this->video('zd-multi', 'Ludochrono - Zzd Multi A et B');

        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $a], $admin);
        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $b], $admin);
        self::assertResponseStatusCodeSame(200);

        foreach ([$a, $b] as $jeu) {
            self::assertSame('zd-multi', $this->call($client, 'GET', "/api/games/$jeu", token: $admin)['ruleVideo']['youtubeId']);
        }
        $file = $this->call($client, 'GET', '/api/admin/videos?tab=manual&q=multi', token: $admin);
        self::assertSame(1, $file['manualTotal']);
        self::assertSame([$a, $b], array_column($file['manual'][0]['games'], 'id'));

        // Un autre jeu qui a déjà cette vidéo ne la perd pas : on retire seulement le lien demandé.
        $this->call($client, 'POST', "/api/admin/videos/$video/detach", ['gameId' => $a], $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($b, (int) $this->row($video)['game_id']);
        self::assertSame('manual', $this->row($video)['match_status']);
        self::assertNull($this->call($client, 'GET', "/api/games/$a", token: $admin)['ruleVideo']);

        $this->call($client, 'POST', "/api/admin/videos/$video/detach", ['gameId' => $b], $admin);
        self::assertSame('detached', $this->row($video)['match_status']);
        self::assertNull($this->row($video)['game_id']);
    }

    // Remplacer la vidéo d'un jeu retire ce seul jeu à l'ancienne, qui garde les autres
    public function testRemplacerNeRetireQueCeJeuALAncienneVideo(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $a = $this->jeu('Zzd Garde A');
        $b = $this->jeu('Zzd Garde B');
        $ancienne = $this->video('zd-garde1', 'Ludochrono - Zzd Garde');
        $neuve = $this->video('zd-garde2', 'Ludochrono - Zzd Garde bis');
        $this->call($client, 'POST', "/api/admin/videos/$ancienne/attach", ['gameId' => $a], $admin);
        $this->call($client, 'POST', "/api/admin/videos/$ancienne/attach", ['gameId' => $b], $admin);

        $this->call($client, 'POST', "/api/admin/videos/$neuve/attach", ['gameId' => $a], $admin);
        self::assertResponseStatusCodeSame(409);
        $this->call($client, 'POST', "/api/admin/videos/$neuve/attach", ['gameId' => $a, 'replace' => true], $admin);
        self::assertResponseStatusCodeSame(200);

        self::assertSame('zd-garde2', $this->call($client, 'GET', "/api/games/$a", token: $admin)['ruleVideo']['youtubeId']);
        self::assertSame('zd-garde1', $this->call($client, 'GET', "/api/games/$b", token: $admin)['ruleVideo']['youtubeId']);
    }

    // F17-S06 : l'admin voit la vidéo en attente avec ses candidats, la rattache (manual), elle apparaît sur la fiche
    public function testAdminRattacheUnePending(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzd Rattache');
        $this->jeu('Zzd Rattache Extension', true);
        $video = $this->video('zd-s06', 'Ludochrono - Zzd Rattache');

        $file = $this->call($client, 'GET', '/api/admin/videos', token: $admin);
        self::assertResponseIsSuccessful();
        $ligne = array_values(array_filter($file['pending'], static fn (array $v): bool => $v['id'] === $video))[0];
        self::assertCount(1, $ligne['candidates'], 'Les extensions ne sont pas proposées.');
        $candidat = $ligne['candidates'][0];
        self::assertSame([$jeu, 'Zzd Rattache', null], [$candidat['id'], $candidat['name'], $candidat['currentVideo']]);
        foreach (['bggId', 'imageUrl', 'year', 'publisher'] as $cle) {
            self::assertArrayHasKey($cle, $candidat, 'De quoi départager deux jeux homonymes.');
        }

        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $jeu], $admin);
        self::assertResponseStatusCodeSame(200);

        self::assertSame('manual', $this->row($video)['match_status']);
        $fiche = $this->call($client, 'GET', "/api/games/$jeu", token: $admin);
        self::assertSame('zd-s06', $fiche['ruleVideo']['youtubeId']);
    }

    // F17-S07 : détacher une auto la passe en detached, plus de vidéo sur la fiche, et la passe de sync ne la reprend pas
    public function testDetacherUneAutoSurvitALaPasse(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzd Detache');
        $video = $this->video('zd-s07', 'Ludochrono - Zzd Detache', 'auto', $jeu);

        $this->call($client, 'POST', "/api/admin/videos/$video/detach", token: $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('detached', $this->row($video)['match_status']);
        self::assertNull($this->call($client, 'GET', "/api/games/$jeu", token: $admin)['ruleVideo']);

        $this->passeDeSync([['zd-s07', 'Ludochrono - Zzd Detache']]);

        self::assertSame('detached', $this->row($video)['match_status']);
        self::assertNull($this->row($video)['game_id']);
    }

    // F17-S07 : « ignorer » une pending la passe en detached ; ignorer une rattachée est refusé
    public function testIgnorerUnePending(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzd Ignore');
        $pending = $this->video('zd-s07b', 'Ludochrono - Zzd Ignore Autre');
        $auto = $this->video('zd-s07c', 'Ludochrono - Zzd Ignore', 'auto', $jeu);

        $this->call($client, 'POST', "/api/admin/videos/$pending/ignore", token: $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('detached', $this->row($pending)['match_status']);

        $this->call($client, 'POST', "/api/admin/videos/$auto/ignore", token: $admin);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('auto', $this->row($auto)['match_status']);
    }

    // F17-S08 : deux « rattacher » successifs (double clic) : un seul effet, mêmes états, pas d'erreur
    public function testRattacherDeuxFoisNAQuUnEffet(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzd Rejeu');
        $video = $this->video('zd-s08', 'Ludochrono - Zzd Rejeu');

        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $jeu], $admin);
        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $jeu], $admin);
        self::assertResponseStatusCodeSame(200);
        $this->call($client, 'POST', "/api/admin/videos/$video/detach", token: $admin);
        $this->call($client, 'POST', "/api/admin/videos/$video/detach", token: $admin);
        self::assertResponseStatusCodeSame(200);

        self::assertSame(0, $this->attachees($jeu));
        self::assertSame('detached', $this->row($video)['match_status']);
    }

    // F17-S09 : remplacer exige la confirmation ; l'ancienne devient detached, une seule vidéo par jeu
    public function testRemplacerDemandeConfirmation(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $jeu = $this->jeu('Zzd Remplace');
        $ancienne = $this->video('zd-s09a', 'Ludochrono - Zzd Remplace', 'auto', $jeu);
        $nouvelle = $this->video('zd-s09b', 'Ludochrono - Zzd Remplace (2)');

        $refus = $this->call($client, 'POST', "/api/admin/videos/$nouvelle/attach", ['gameId' => $jeu], $admin);
        self::assertResponseStatusCodeSame(409);
        self::assertSame($ancienne, $refus['current']['id']);
        self::assertSame('auto', $this->row($ancienne)['match_status']);
        self::assertSame('pending', $this->row($nouvelle)['match_status']);

        $this->call($client, 'POST', "/api/admin/videos/$nouvelle/attach", ['gameId' => $jeu, 'replace' => true], $admin);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('detached', $this->row($ancienne)['match_status']);
        self::assertSame('manual', $this->row($nouvelle)['match_status']);
        self::assertSame(1, $this->attachees($jeu));
        self::assertSame('zd-s09b', $this->call($client, 'GET', "/api/games/$jeu", token: $admin)['ruleVideo']['youtubeId']);
    }

    // F17-S09 : cibles invalides (jeu inconnu, extension, vidéo indisponible)
    public function testRattachementInvalide(): void
    {
        $client = static::createClient();
        $admin = $this->admin($client);
        $extension = $this->jeu('Zzd Extension cible', true);
        $jeu = $this->jeu('Zzd Cible');
        $video = $this->video('zd-s09c', 'Ludochrono - Zzd Cible');
        $morte = $this->video('zd-s09d', 'Ludochrono - Zzd Morte', 'pending', null, false);

        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => $extension], $admin);
        self::assertResponseStatusCodeSame(404);
        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => 999999999], $admin);
        self::assertResponseStatusCodeSame(404);
        $this->call($client, 'POST', "/api/admin/videos/$video/attach", ['gameId' => 'x'], $admin);
        self::assertResponseStatusCodeSame(422);
        $this->call($client, 'POST', "/api/admin/videos/$morte/attach", ['gameId' => $jeu], $admin);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('pending', $this->row($video)['match_status']);
    }

    // F17-S11 : la CSP servie par Caddy ajoute exactement frame-src nocookie et img-src ytimg, rien d'autre
    public function testLaCspAjouteExactementDeuxHotes(): void
    {
        // Dans le conteneur, le dépôt n'est pas monté : le Caddyfile embarqué dans l'image fait foi.
        $chemin = self::premierExistant([\dirname(__DIR__, 3).'/docker/php/Caddyfile', '/etc/caddy/Caddyfile.nominal']);
        self::assertNotNull($chemin, 'Caddyfile introuvable.');
        $caddyfile = (string) file_get_contents($chemin);
        self::assertSame(1, preg_match('/^header Content-Security-Policy "([^"]+)"/m', $caddyfile, $m));
        $directives = [];
        foreach (array_map('trim', explode(';', $m[1])) as $directive) {
            [$name, $sources] = array_pad(explode(' ', $directive, 2), 2, '');
            $directives[$name] = $sources;
        }

        self::assertSame("'self' data: https://*.geekdo-images.com https://i.ytimg.com", $directives['img-src']);
        self::assertSame('https://www.youtube-nocookie.com', $directives['frame-src']);
        self::assertSame("'self'", $directives['default-src']);
        // F26 : compilation du WebAssembly du lecteur de codes-barres, sans eval.
        self::assertSame("'self' 'wasm-unsafe-eval'", $directives['script-src']);
        self::assertSame("'self'", $directives['connect-src']);
        self::assertSame("'none'", $directives['frame-ancestors']);
        preg_match_all('#https?://[^\s;"]+#', $m[1], $hotes);
        self::assertEqualsCanonicalizing(['https://*.geekdo-images.com', 'https://i.ytimg.com', 'https://www.youtube-nocookie.com'], $hotes[0]);
    }

    /** @param list<string> $chemins */
    private static function premierExistant(array $chemins): ?string
    {
        foreach ($chemins as $chemin) {
            if (is_file($chemin)) {
                return $chemin;
            }
        }

        return null;
    }

    /** @param list<array{0: string, 1: string}> $videos */
    private function passeDeSync(array $videos): void
    {
        static::ensureKernelShutdown();
        static::bootKernel();
        $items = array_map(static fn (array $v): array => [
            'snippet' => ['title' => $v[1], 'resourceId' => ['videoId' => $v[0]]],
            'contentDetails' => ['videoId' => $v[0], 'videoPublishedAt' => '2026-01-10T10:00:00Z'],
        ], $videos);
        static::getContainer()->set('test.youtube_http_client', new MockHttpClient(
            new MockResponse(json_encode(['items' => $items], \JSON_THROW_ON_ERROR)),
        ));
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        self::assertSame(0, $application->run(new ArrayInput(['command' => 'app:videos:sync']), new BufferedOutput()));
    }
}
