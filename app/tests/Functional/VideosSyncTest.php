<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** F16 : import de la playlist LudoChrono et rapprochement. Aucun appel réel à YouTube : client simulé. */
final class VideosSyncTest extends KernelTestCase
{
    private const KEY = 'AIzaFAKE-cle-de-test-0000';

    /** @var list<array{url: string, headers: array<mixed>}> */
    private array $requests = [];

    private string $output = '';

    /** @param list<MockResponse|\Closure> $responses */
    private function client(array $responses): void
    {
        $this->requests = [];
        // Noyau neuf : les services déjà construits (client, synchroniseur) garderaient l'ancien client simulé.
        static::ensureKernelShutdown();
        static::bootKernel();
        static::getContainer()->set('test.youtube_http_client', new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['url' => $url, 'headers' => $options['headers'] ?? []];
            $next = array_shift($responses) ?? new MockResponse('{}', ['http_code' => 500]);

            return $next instanceof \Closure ? $next() : $next;
        }));
    }

    private function sync(): int
    {
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $out = new BufferedOutput();
        $code = $application->run(new ArrayInput(['command' => 'app:videos:sync']), $out);
        $this->output = $out->fetch();

        return $code;
    }

    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    protected function setUp(): void
    {
        static::bootKernel();
    }

    /** @param list<array{0: string, 1: string, 2?: string}> $videos [id, titre, date ISO] */
    private static function page(array $videos, ?string $next = null): MockResponse
    {
        $items = [];
        foreach ($videos as $v) {
            $deleted = 'Deleted video' === $v[1];
            $items[] = [
                'snippet' => ['title' => $v[1], 'resourceId' => ['videoId' => $v[0]]],
                'contentDetails' => $deleted ? ['videoId' => $v[0]] : ['videoId' => $v[0], 'videoPublishedAt' => $v[2] ?? '2026-01-10T10:00:00Z'],
            ];
        }

        return new MockResponse(json_encode(['items' => $items] + (null !== $next ? ['nextPageToken' => $next] : []), \JSON_THROW_ON_ERROR));
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[\"Dice Rolling\"]', ?, '[]', '[]', '[]', NOW())",
            ['zv'.md5($nom.random_int(0, \PHP_INT_MAX)), $nom, $extension ? 'true' : 'false'],
        );

        return (int) $this->conn()->lastInsertId();
    }

    /** @return array<string, mixed>|false */
    private function video(string $youtubeId): array|false
    {
        return $this->conn()->fetchAssociative('SELECT * FROM rule_video WHERE youtube_id = ?', [$youtubeId]);
    }

    // F16-S01 : une playlist de 3 vidéos crée 3 lignes (sur deux pages de 50 : jeton de page suivi, clé en en-tête)
    public function testUnePlaylistDeTroisVideosCreeTroisLignes(): void
    {
        $this->client([
            self::page([['zv-a1', 'Ludochrono - Zzv Inconnu A'], ['zv-a2', 'Ludochrono - Zzv Inconnu B']], 'PAGE2'),
            self::page([['zv-a3', 'Ludochrono - Zzv Inconnu C']]),
        ]);

        self::assertSame(0, $this->sync());

        self::assertSame(3, (int) $this->conn()->fetchOne("SELECT COUNT(*) FROM rule_video WHERE youtube_id LIKE 'zv-a%'"));
        self::assertCount(2, $this->requests);
        self::assertStringContainsString('maxResults=50', $this->requests[0]['url']);
        self::assertStringContainsString('pageToken=PAGE2', $this->requests[1]['url']);
        self::assertStringNotContainsString(self::KEY, $this->requests[0]['url'], 'La clé ne voyage jamais dans l\'URL.');
        self::assertSame('pending', $this->video('zv-a1')['match_status']);
    }

    // F16-S02 : deux passes, pas de doublon
    public function testRejouerLaPasseNeCreePasDeDoublon(): void
    {
        $playlist = [['zv-b1', 'Ludochrono - Zzv Rejeu'], ['zv-b2', 'Ludochrono - Zzv Rejeu Deux']];
        $this->client([self::page($playlist), self::page($playlist)]);

        $this->sync();
        $this->sync();

        self::assertSame(2, (int) $this->conn()->fetchOne("SELECT COUNT(*) FROM rule_video WHERE youtube_id LIKE 'zv-b%'"));
    }

    // F16-S03 : « Ludochrono - Azul » rapproché du jeu Azul en `auto`
    public function testUnTitreEgalAUnSeulJeuDeBaseEstRattacheEnAuto(): void
    {
        $azul = $this->jeu('Zzv Azul');
        $this->client([self::page([['zv-c1', 'Ludochrono - Zzv Azul']])]);

        $this->sync();

        $video = $this->video('zv-c1');
        self::assertSame('auto', $video['match_status']);
        self::assertSame($azul, (int) $video['game_id']);
    }

    // F16-S04 (niveau fonctionnel) : accents, casse et ponctuation donnent les mêmes candidats
    public function testAccentsCasseEtPonctuationDonnentLeMemeCandidat(): void
    {
        $jeu = $this->jeu("Zzv L'Île Étrange");
        $this->client([self::page([['zv-d1', 'LUDOCHRONO - zzv l ile etrange !']])]);

        $this->sync();

        self::assertSame($jeu, (int) $this->video('zv-d1')['game_id']);
    }

    // F16-S05 : deux jeux de même nom, `pending`
    public function testDeuxJeuxDeMemeNomLaissentLaVideoEnAttente(): void
    {
        $this->jeu('Zzv Doublon');
        $this->jeu('Zzv Doublon');
        $this->client([self::page([['zv-e1', 'Ludochrono - Zzv Doublon'], ['zv-e2', 'Ludochrono - Zzv Introuvable']])]);

        $this->sync();

        foreach (['zv-e1', 'zv-e2'] as $id) {
            $video = $this->video($id);
            self::assertSame('pending', $video['match_status']);
            self::assertNull($video['game_id']);
        }
    }

    // F16-S06 : une extension homonyme n'est jamais candidate
    public function testUneExtensionHomonymeEstIgnoree(): void
    {
        $base = $this->jeu('Zzv Extensible');
        $extension = $this->jeu('Zzv Extensible', extension: true);
        $seule = $this->jeu('Zzv Seule Extension', extension: true);
        $this->client([self::page([['zv-f1', 'Ludochrono - Zzv Extensible'], ['zv-f2', 'Ludochrono - Zzv Seule Extension']])]);

        $this->sync();

        $f1 = $this->video('zv-f1');
        self::assertSame('auto', $f1['match_status'], 'L\'extension ne compte pas parmi les candidats : un seul jeu de base reste.');
        self::assertSame($base, (int) $f1['game_id']);
        self::assertNotSame($extension, (int) $f1['game_id']);
        $f2 = $this->video('zv-f2');
        self::assertSame('pending', $f2['match_status']);
        self::assertNull($f2['game_id']);
        self::assertNotSame($seule, (int) ($f2['game_id'] ?? 0));
    }

    // F16-S07 : deux vidéos pour un jeu, la plus récente reste rattachée, l'autre passe `pending`
    public function testLaPlusRecenteResteRattachee(): void
    {
        $jeu = $this->jeu('Zzv Deux Videos');
        $this->client([self::page([
            ['zv-g1', 'Ludochrono - Zzv Deux Videos', '2025-03-01T10:00:00Z'],
            ['zv-g2', 'Ludochrono - Zzv Deux Videos', '2026-02-01T10:00:00Z'],
        ])]);

        $this->sync();

        self::assertSame('pending', $this->video('zv-g1')['match_status']);
        self::assertNull($this->video('zv-g1')['game_id']);
        self::assertSame('auto', $this->video('zv-g2')['match_status']);
        self::assertSame($jeu, (int) $this->video('zv-g2')['game_id']);
    }

    // F16-S07 : à égalité de date, aucun choix au hasard
    public function testAEgaliteDeDateAucuneNEstChoisie(): void
    {
        $this->jeu('Zzv Egalite');
        $this->client([self::page([
            ['zv-h1', 'Ludochrono - Zzv Egalite', '2026-02-01T10:00:00Z'],
            ['zv-h2', 'Ludochrono - Zzv Egalite', '2026-02-01T10:00:00Z'],
        ])]);

        $this->sync();

        self::assertSame('pending', $this->video('zv-h1')['match_status']);
        self::assertSame('pending', $this->video('zv-h2')['match_status']);
    }

    // F16-S08 : `manual` et `detached` survivent à une nouvelle passe
    public function testUnRattachementManuelOuDetacheSurvitALaPasseSuivante(): void
    {
        $jeuManuel = $this->jeu('Zzv Manuel Cible');
        $autre = $this->jeu('Zzv Manuel Autre');
        $jeuDetache = $this->jeu('Zzv Detache');
        $playlist = [['zv-i1', 'Ludochrono - Zzv Manuel Autre'], ['zv-i2', 'Ludochrono - Zzv Detache'], ['zv-i3', 'Ludochrono - Zzv Manuel Cible']];
        $this->client([self::page($playlist), self::page($playlist)]);
        $this->sync();
        $this->conn()->executeStatement("UPDATE rule_video SET match_status = 'manual', game_id = ? WHERE youtube_id = 'zv-i1'", [$jeuManuel]);
        $this->conn()->executeStatement("UPDATE rule_video SET match_status = 'detached', game_id = NULL WHERE youtube_id = 'zv-i2'");

        $this->sync();

        $manuel = $this->video('zv-i1');
        self::assertSame('manual', $manuel['match_status']);
        self::assertSame($jeuManuel, (int) $manuel['game_id'], 'Le titre désignerait un autre jeu : le choix manuel prime.');
        $detache = $this->video('zv-i2');
        self::assertSame('detached', $detache['match_status']);
        self::assertNull($detache['game_id']);
        self::assertNotSame($jeuDetache, (int) $detache['game_id']);
        // Le jeu tenu à la main ne reçoit pas une seconde vidéo automatique.
        self::assertSame('pending', $this->video('zv-i3')['match_status']);
        self::assertNotSame($autre, (int) $manuel['game_id']);
    }

    // F16-S09 : quota dépassé, rien n'est effacé et une alerte part
    public function testUnQuotaDepasseNEffacePasLaTableEtAlerte(): void
    {
        $jeu = $this->jeu('Zzv Quota');
        $this->client([self::page([['zv-j1', 'Ludochrono - Zzv Quota']])]);
        $this->sync();
        self::assertSame('auto', $this->video('zv-j1')['match_status']);

        $this->client([new MockResponse(json_encode(['error' => ['code' => 403, 'errors' => [['reason' => 'quotaExceeded']]]], \JSON_THROW_ON_ERROR), ['http_code' => 403])]);
        $code = $this->sync();

        self::assertSame(1, $code);
        $video = $this->video('zv-j1');
        self::assertSame('auto', $video['match_status']);
        self::assertSame($jeu, (int) $video['game_id']);
        self::assertTrue($video['available']);
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'to', 'alerte@aqoj.test');
        self::assertEmailHtmlBodyContains(self::getMailerMessage(), 'Quota YouTube');
        $job = $this->conn()->fetchAssociative("SELECT status, metrics FROM job_run WHERE command = 'app:videos:sync' ORDER BY id DESC LIMIT 1");
        self::assertSame('failed', $job['status']);
        self::assertSame('quota', json_decode($job['metrics'], true)['arret']);
    }

    // F16-S10 : clé invalide et erreur de transport, ni le journal ni la sortie ni le job_run ne portent la clé
    public function testAucuneTraceNePorteLaCle(): void
    {
        $this->client([
            new MockResponse(json_encode(['error' => ['code' => 400, 'errors' => [['reason' => 'keyInvalid']]]], \JSON_THROW_ON_ERROR), ['http_code' => 400]),
            static fn () => throw new TransportException('Connexion impossible vers https://www.googleapis.com/?key='.self::KEY),
        ]);

        self::assertSame(1, $this->sync());
        $this->assertSansCle();
        self::assertStringContainsString('Clé YouTube refusée', $this->output);

        self::assertSame(1, $this->sync());
        $this->assertSansCle();
    }

    private function assertSansCle(): void
    {
        self::assertStringNotContainsString(self::KEY, $this->output);
        $jobs = $this->conn()->fetchAllAssociative("SELECT metrics::text AS m, COALESCE(error, '') AS e, arguments FROM job_run WHERE command = 'app:videos:sync'");
        self::assertNotSame([], $jobs);
        foreach ($jobs as $job) {
            self::assertStringNotContainsString(self::KEY, implode(' ', $job));
        }
        foreach (self::getMessages() as $message) {
            self::assertStringNotContainsString(self::KEY, $message->toString());
        }
    }

    /** @return list<\Symfony\Component\Mime\RawMessage> */
    private static function getMessages(): array
    {
        return self::getMailerMessages();
    }

    // F16-S11 : un youtube_id en double est refusé par la base
    public function testUnYoutubeIdEnDoubleEstRefuseParLaBase(): void
    {
        $sql = "INSERT INTO rule_video (youtube_id, title, published_at, fetched_at) VALUES ('zv-k1', 'Ludochrono - Zzv Unique', NOW(), NOW())";
        $this->conn()->executeStatement($sql);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->conn()->executeStatement($sql);
    }

    // Règle « vidéo supprimée » : conservée, rattachement gardé, marquée indisponible
    public function testUneVideoSupprimeeEstConserveeEtMarqueeIndisponible(): void
    {
        $jeu = $this->jeu('Zzv Supprimee');
        $this->client([self::page([['zv-l1', 'Ludochrono - Zzv Supprimee'], ['zv-l2', 'Ludochrono - Zzv Retiree']]), self::page([['zv-l1', 'Deleted video']])]);
        $this->sync();

        $this->sync();

        $supprimee = $this->video('zv-l1');
        self::assertFalse($supprimee['available']);
        self::assertSame('Ludochrono - Zzv Supprimee', $supprimee['title']);
        self::assertSame($jeu, (int) $supprimee['game_id']);
        self::assertFalse($this->video('zv-l2')['available'], 'Une vidéo absente de la playlist complète est marquée indisponible.');
    }

    // Sans clé ni playlist : aucun appel, aucun effacement
    public function testSansConfigurationAucunAppelNEstFait(): void
    {
        $client = new \App\Video\YoutubePlaylistClient(new MockHttpClient(static function (): MockResponse {
            self::fail('Aucun appel attendu.');
        }), '', '');

        $this->expectException(\App\Video\YoutubeApiException::class);
        $client->fetchAll();
    }
}
