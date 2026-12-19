<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F27 : modération des codes-barres en administration. */
final class AdminBarcodesTest extends ApiTestCase
{
    private const CODE = '3760267990656';
    private const AUTRE_CODE = '3770000010510';

    private KernelBrowser $client;
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->admin = $this->register($this->client, 'f27-admin@example.test');
        $this->sql("UPDATE app_user SET is_admin = true WHERE email = 'f27-admin@example.test'");
    }

    /** F27-S01 et F27-S08 */
    public function testValiderCreeUnLienAdminEtVideLaFileDeCeCode(): void
    {
        $a = $this->jeu('Zzmod A');
        $id = $this->proposer(self::CODE, $a, $this->auteur());
        $this->proposer(self::AUTRE_CODE, $a);

        $file = $this->api('GET', '');
        self::assertSame(2, $file['total']);
        self::assertSame([self::CODE, self::AUTRE_CODE], array_column($file['items'], 'code'));
        self::assertSame(['f27-membre@example.test', null], array_column($file['items'], 'author'));
        self::assertNull($file['items'][0]['current']);
        self::assertSame(2, $this->call($this->client, 'GET', '/api/admin/stats', token: $this->admin)['barcodes']['pending']);

        $this->api('POST', "/proposals/$id/approve");

        self::assertResponseIsSuccessful();
        self::assertSame(['game_id' => $a, 'source' => 'admin'], $this->lien());
        self::assertSame([self::AUTRE_CODE], array_column($this->propositions(), 'code'));
        self::assertNull($this->propositions()[0]['user_id']);
    }

    /** F27-S02 et F27-S08 */
    public function testRefuserSupprimeLaLigneSansToucherAuLien(): void
    {
        $a = $this->jeu('Zzmod A');
        $b = $this->jeu('Zzmod B');
        $this->lier($a);
        $id = $this->proposer(self::CODE, $b, $this->auteur());

        $this->api('DELETE', "/proposals/$id");

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->propositions());
        self::assertSame(['game_id' => $a, 'source' => 'myludo'], $this->lien());
        // Un refus n'empêche pas une nouvelle proposition.
        $this->proposer(self::CODE, $b);
        self::assertCount(1, $this->propositions());
    }

    /** F27-S03 */
    public function testFileVideEtDeuxJeuxPourUnCode(): void
    {
        self::assertSame(['items' => [], 'total' => 0, 'pageSize' => 20], $this->api('GET', ''));

        $a = $this->jeu('Zzmod A');
        $this->proposer(self::CODE, $a);
        $id = $this->proposer(self::CODE, $this->jeu('Zzmod B'));
        self::assertCount(2, $this->api('GET', '')['items']);
        $b = $this->propositions()[1]['game_id'];

        $this->api('POST', "/proposals/$id/approve");

        self::assertSame($b, $this->lien()['game_id'] ?? null);
        self::assertSame(0, $this->api('GET', '')['total']);
    }

    /** F27-S03 : vingt lignes par page, la plus ancienne d'abord. */
    public function testLaFileEstPaginee(): void
    {
        $a = $this->jeu('Zzmod A');
        for ($i = 1; $i <= 21; ++$i) {
            $this->proposer((string) (2000000000000 + $i), $a);
        }

        self::assertCount(20, $this->api('GET', '')['items']);
        self::assertSame(['2000000000021'], array_column($this->api('GET', '?offset=20')['items'], 'code'));
    }

    /** F27-S04 et F27-S07 */
    public function testUnePropositionDejaTraiteeRend404SansDoublerLeLien(): void
    {
        $a = $this->jeu('Zzmod A');
        $id = $this->proposer(self::CODE, $a);
        $this->api('POST', "/proposals/$id/approve");

        $this->api('POST', "/proposals/$id/approve");
        self::assertResponseStatusCodeSame(404);
        $this->api('DELETE', "/proposals/$id");
        self::assertResponseStatusCodeSame(404);

        self::assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM game_barcode'));
    }

    /** F27-S05 */
    public function testUnMembreRecoit403EtUnAnonyme401(): void
    {
        $membre = $this->register($this->client, 'f27-droits@example.test');
        $id = $this->proposer(self::CODE, $this->jeu('Zzmod A'));
        $this->lier($this->jeu('Zzmod B'), self::AUTRE_CODE);
        $routes = [
            ['GET', ''], ['POST', "/proposals/$id/approve"], ['DELETE', "/proposals/$id"],
            ['GET', '/links?q=Zzmod'], ['PUT', '/links/'.self::AUTRE_CODE], ['DELETE', '/links/'.self::AUTRE_CODE],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->call($this->client, $method, '/api/admin/barcodes'.$uri, token: $membre);
            self::assertResponseStatusCodeSame(403, "$method $uri");
            $this->call($this->client, $method, '/api/admin/barcodes'.$uri);
            self::assertResponseStatusCodeSame(401, "$method $uri");
        }
        self::assertCount(1, $this->propositions());
    }

    /** F27-S06 */
    public function testRemplacerUnLienExigeUneConfirmation(): void
    {
        $a = $this->jeu('Zzmod A');
        $b = $this->jeu('Zzmod B');
        $this->lier($a);
        $id = $this->proposer(self::CODE, $b);
        self::assertSame($a, $this->api('GET', '')['items'][0]['current']['id']);

        $this->api('POST', "/proposals/$id/approve");

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['game_id' => $a, 'source' => 'myludo'], $this->lien());
        self::assertCount(1, $this->propositions());

        $this->api('POST', "/proposals/$id/approve", ['replace' => true]);

        self::assertResponseIsSuccessful();
        self::assertSame(['game_id' => $b, 'source' => 'admin'], $this->lien());
        self::assertSame([], $this->propositions());
    }

    /** Behind et Behind: Purple : valider en « ajoutant » garde le premier jeu, et chaque lien se retire seul. */
    public function testAjouterUnJeuAUnCodeDejaLieEtRetirerUnSeulLien(): void
    {
        $a = $this->jeu('Zzmod Behind');
        $b = $this->jeu('Zzmod Purple');
        $this->lier($a);
        $id = $this->proposer(self::CODE, $b);

        $this->api('POST', "/proposals/$id/approve", ['add' => true]);

        self::assertResponseIsSuccessful();
        self::assertSame([$a, $b], array_map('intval', $this->db()->fetchFirstColumn('SELECT game_id FROM game_barcode WHERE code = ? ORDER BY game_id', [self::CODE])));
        self::assertSame([], $this->propositions());

        $this->api('DELETE', '/links/'.self::CODE.'?gameId='.$b);

        self::assertResponseStatusCodeSame(204);
        self::assertSame($a, $this->lien()['game_id']);

        $this->api('PUT', '/links/'.self::CODE, ['gameId' => $b, 'from' => $a]);

        self::assertResponseIsSuccessful();
        self::assertSame($b, $this->lien()['game_id']);
    }

    /** Critère : un lien validé peut être retrouvé, corrigé ou retiré. */
    public function testUnLienValideSeCorrigeOuSeRetire(): void
    {
        $a = $this->jeu('Zzmod Pêche');
        $b = $this->jeu('Zzmod Autre');
        $this->lier($a);

        self::assertSame([], $this->api('GET', '/links')['items']);
        self::assertSame([self::CODE], array_column($this->api('GET', '/links?q=zzmod+peche')['items'], 'code'));
        self::assertSame([self::CODE], array_column($this->api('GET', '/links?q=376026')['items'], 'code'));
        self::assertSame(0, $this->api('GET', '/links?q=%25')['total']);

        $this->api('PUT', '/links/'.self::CODE, ['gameId' => $b]);
        self::assertResponseIsSuccessful();
        self::assertSame(['game_id' => $b, 'source' => 'admin'], $this->lien());

        $this->api('PUT', '/links/'.self::CODE, ['gameId' => 999999999]);
        self::assertResponseStatusCodeSame(404);
        $this->api('PUT', '/links/'.self::CODE, []);
        self::assertResponseStatusCodeSame(422);

        $this->api('DELETE', '/links/'.self::CODE);
        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->lien());
        $this->api('DELETE', '/links/'.self::CODE);
        self::assertResponseStatusCodeSame(404);
        $this->api('PUT', '/links/'.self::CODE, ['gameId' => $b]);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function api(string $method, string $uri, ?array $body = null): array
    {
        return $this->call($this->client, $method, '/api/admin/barcodes'.$uri, $body, $this->admin);
    }

    private function auteur(): int
    {
        $this->register($this->client, 'f27-membre@example.test');

        return (int) $this->db()->fetchOne("SELECT id FROM app_user WHERE email = 'f27-membre@example.test'");
    }

    private function jeu(string $nom): int
    {
        $this->sql(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, false, '[]', NOW())",
            ['zzmod'.substr(md5($nom), 0, 12), $nom],
        );

        return (int) $this->db()->lastInsertId();
    }

    private function proposer(string $code, int $jeu, ?int $auteur = null): int
    {
        $this->sql('INSERT INTO barcode_proposal (code, game_id, user_id) VALUES (?, ?, ?)', [$code, $jeu, $auteur]);

        return (int) $this->db()->lastInsertId();
    }

    private function lier(int $jeu, string $code = self::CODE): void
    {
        $this->sql("INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, 'myludo')", [$code, $jeu]);
    }

    /** @return array{game_id: int, source: string}|null */
    private function lien(): ?array
    {
        return $this->db()->fetchAssociative('SELECT game_id, source FROM game_barcode WHERE code = ?', [self::CODE]) ?: null;
    }

    /** @return list<array{code: string, game_id: int, user_id: ?int}> */
    private function propositions(): array
    {
        return $this->db()->fetchAllAssociative('SELECT code, game_id, user_id FROM barcode_proposal ORDER BY id');
    }

    /** @param list<mixed> $params */
    private function sql(string $sql, array $params = []): void
    {
        $this->db()->executeStatement($sql, $params);
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }
}
