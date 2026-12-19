<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F26 : lecture d'un code-barres et proposition d'un jeu. */
final class BarcodeScanTest extends ApiTestCase
{
    private const CODE = '3760267990656';

    private KernelBrowser $client;
    private string $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->member = $this->register($this->client, 'f26@example.test');
    }

    /** F26-S01 : la fiche courte du jeu lié. */
    public function testUnCodeConnuRendLeJeuLie(): void
    {
        $game = $this->game('Zzscan A');
        $this->link($game);

        $data = $this->api('GET', self::CODE);

        self::assertResponseIsSuccessful();
        // La fiche complète d'une carte de liste (joueurs, durée, notes…), plus la possession.
        self::assertSame($game, $data['game']['id']);
        self::assertSame('Zzscan A', $data['game']['name']);
        self::assertSame(2020, $data['game']['yearPublished']);
        self::assertFalse($data['game']['owned']);
        foreach (['minPlayers', 'maxPlayers', 'playingTime', 'complexity', 'audienceFamilies'] as $key) {
            self::assertArrayHasKey($key, $data['game']);
        }
    }

    /** F28-S02 : un jeu déjà possédé est signalé, pour ce membre seulement. */
    public function testUnJeuDejaPossedeEstSignale(): void
    {
        $game = $this->game('Zzscan A');
        $this->link($game);
        $this->call($this->client, 'PUT', '/api/library/'.$game, null, $this->member);

        self::assertTrue($this->api('GET', self::CODE)['game']['owned']);
        $other = $this->register($this->client, 'f28-autre@example.test');
        self::assertFalse($this->call($this->client, 'GET', '/api/barcodes/'.self::CODE, null, $other)['game']['owned']);
    }

    /** F26-S02 */
    public function testUnCodeInconnuRend404PuisLaPropositionPorteLeNomDuMembre(): void
    {
        $game = $this->game('Zzscan A');
        self::assertSame(self::CODE, $this->api('GET', self::CODE)['barcode']);
        self::assertResponseStatusCodeSame(404);

        $this->propose(self::CODE, $game);

        self::assertResponseStatusCodeSame(204);
        $userId = (int) $this->db()->fetchOne("SELECT id FROM app_user WHERE email = 'f26@example.test'");
        self::assertSame([['code' => self::CODE, 'game_id' => $game, 'user_id' => $userId]], $this->proposals());
        // Aucun lien validé n'est créé.
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM game_barcode'));
    }

    /** F26-S03 */
    public function testUnUpcATrouveLeLienEnEan13(): void
    {
        $game = $this->game('Zzscan A');
        $this->link($game, '0036000291452');

        self::assertSame($game, $this->api('GET', '036000291452')['game']['id']);
    }

    /** F26-S04 */
    public function testCodeInvalideEtJeuInexistantRendent422(): void
    {
        $game = $this->game('Zzscan A');
        foreach (['3760267990657', 'abcdefgh', '123', '3760267990656.json'] as $code) {
            $data = $this->api('GET', $code);
            self::assertResponseStatusCodeSame(422, $code);
            self::assertNotSame('', $data['error']);
            $this->propose($code, $game);
            self::assertResponseStatusCodeSame(422, $code);
        }
        foreach ([999999999, 0, '1', null, 99999999999] as $gameId) {
            $this->api('POST', self::CODE.'/proposals', ['gameId' => $gameId]);
            self::assertResponseStatusCodeSame(422, var_export($gameId, true));
        }
        self::assertSame([], $this->proposals());
    }

    /** F26-S06 */
    public function testUnAnonymeRecoit401SurLesDeuxRoutes(): void
    {
        $this->call($this->client, 'GET', '/api/barcodes/'.self::CODE);
        self::assertResponseStatusCodeSame(401);
        $this->call($this->client, 'POST', '/api/barcodes/'.self::CODE.'/proposals', ['gameId' => $this->game('Zzscan A')]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->proposals());
    }

    /** F26-S07 : le jeu proposé est déjà lié au code. */
    public function testUnCodeValideEntreTempsRend409AvecLeJeuValide(): void
    {
        $validated = $this->game('Zzscan A');
        $this->api('GET', self::CODE);
        $this->link($validated);

        $data = $this->propose(self::CODE, $validated);

        self::assertResponseStatusCodeSame(409);
        self::assertSame($validated, $data['game']['id']);
        self::assertSame([], $this->proposals());
    }

    /** Deux boîtes, un même code : un autre jeu se propose sur un code déjà lié, et le scan rend les deux jeux. */
    public function testUnCodeDejaLiePeutRecevoirUnAutreJeu(): void
    {
        $validated = $this->game('Zzscan A');
        $other = $this->game('Zzscan B');
        $this->link($validated);

        $this->propose(self::CODE, $other);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->proposals());

        $this->link($other);
        $data = $this->api('GET', self::CODE);
        self::assertSame([$validated, $other], array_column($data['games'], 'id'));
        self::assertSame($validated, $data['game']['id']);
    }

    /** F26-S08 */
    public function testRejouerUneProposition(): void
    {
        $game = $this->game('Zzscan A');
        for ($i = 0; $i < 25; ++$i) {
            $this->propose(self::CODE, $game);
            self::assertResponseStatusCodeSame(204);
        }
        self::assertCount(1, $this->proposals());

        // Le rejeu n'a pas entamé le quota du jour.
        $this->propose('3770000010510', $game);
        self::assertResponseStatusCodeSame(204);
    }

    /** F26-S09 */
    public function testLaVingtEtUniemePropositionDuJourRend429(): void
    {
        $game = $this->game('Zzscan A');
        for ($i = 1; $i <= 20; ++$i) {
            $this->propose($this->ean($i), $game);
            self::assertResponseStatusCodeSame(204);
        }

        $data = $this->propose($this->ean(21), $game);

        self::assertResponseStatusCodeSame(429);
        self::assertNotSame('', $data['error']);
        self::assertCount(20, $this->proposals());
    }

    /** F26-S10 : le canal applicatif ne porte ni code ni identifiant de membre. */
    public function testRienDansLesJournauxApplicatifs(): void
    {
        $this->client->disableReboot();
        $handler = new TestHandler();
        foreach (['monolog.logger', 'monolog.logger.jobs'] as $id) {
            $logger = static::getContainer()->get($id);
            self::assertInstanceOf(Logger::class, $logger);
            $logger->pushHandler($handler);
        }
        $game = $this->game('Zzscan A');

        $this->api('GET', self::CODE);
        $this->propose(self::CODE, $game);
        $this->link($game);
        $this->api('GET', self::CODE);
        $this->propose(self::CODE, $game);
        $this->api('GET', 'abc');

        self::assertSame([], array_map(static fn ($record) => $record->message, $handler->getRecords()));
    }

    private function ean(int $n): string
    {
        $digits = str_pad((string) (200000000000 + $n), 12, '0', \STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split(strrev($digits)) as $position => $digit) {
            $sum += (int) $digit * (0 === $position % 2 ? 3 : 1);
        }

        return $digits.((10 - $sum % 10) % 10);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function api(string $method, string $uri, ?array $body = null): array
    {
        return $this->call($this->client, $method, '/api/barcodes/'.$uri, $body, $this->member);
    }

    /** @return array<string, mixed> */
    private function propose(string $code, int $game): array
    {
        return $this->api('POST', $code.'/proposals', ['gameId' => $game]);
    }

    private function game(string $name): int
    {
        $this->db()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, false, '[]', NOW())",
            ['zzscan'.substr(md5($name), 0, 12), $name],
        );

        return (int) $this->db()->lastInsertId();
    }

    private function link(int $game, string $code = self::CODE): void
    {
        $this->db()->executeStatement("INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, 'myludo')", [$code, $game]);
    }

    /** @return list<array{code: string, game_id: int, user_id: int}> */
    private function proposals(): array
    {
        return $this->db()->fetchAllAssociative('SELECT code, game_id, user_id FROM barcode_proposal ORDER BY id');
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }
}
