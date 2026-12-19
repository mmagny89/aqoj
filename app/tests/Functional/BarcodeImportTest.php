<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F25 : ce que l'import MyLudo apprend des codes-barres. */
final class BarcodeImportTest extends ApiTestCase
{
    private const CODE = '3760267990656';
    private const AUTRE_CODE = '3770000010510';

    /** F25-S01, durci : un membre ne lie jamais un code d'emblée, même quand le titre envoyé désigne bien le jeu. */
    public function testUneLigneReconnueNeCreeQueDesPropositions(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-nominal@example.test');
        $jeu = $this->jeu('Zzcb Nominal');

        $csv = "ID;Titre;Sous-titre;Édition;Type;EAN\n1;Zzcb Nominal;;2020;basegame;".self::CODE.','.self::AUTRE_CODE."\n";
        $ligne = $this->call($client, 'POST', '/api/myludo/analyze', ['csv' => $csv], $token)['rows'][0];
        self::assertSame([self::CODE, self::AUTRE_CODE], $ligne['codes']);

        $this->importer($client, $token, [['gameId' => $jeu, 'codes' => $ligne['codes'], 'title' => $ligne['title'], 'subtitle' => $ligne['subtitle'], 'year' => $ligne['year']]]);

        self::assertNull($this->lien(self::CODE));
        self::assertNull($this->lien(self::AUTRE_CODE));
        self::assertSame(
            [['game_id' => $jeu, 'auteur' => 'cb-nominal@example.test'], ['game_id' => $jeu, 'auteur' => 'cb-nominal@example.test']],
            $this->propositions(),
        );
    }

    /** Le titre vient du navigateur avec le code : un code choisi et le vrai titre d'un jeu ne valident rien. */
    public function testUnCodeInventeAvecLeVraiTitreNeSeLiePasTouteSeul(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-faussaire@example.test');
        $jeu = $this->jeu('Zzcb Cible');

        $this->importer($client, $token, [$this->ligne($jeu, 'Zzcb Cible', self::AUTRE_CODE)]);

        self::assertSame(0, $this->compter('game_barcode'));
        self::assertCount(1, $this->propositions());
    }

    /** F25-S01 : une ligne d'extension reste une proposition. */
    public function testUneExtensionReconnueNeCreeQuUneProposition(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-extension@example.test');
        $jeu = $this->jeu('Zzcb Extension', extension: true);

        $this->importer($client, $token, [['isExpansion' => true] + $this->ligne($jeu, 'Zzcb Extension')]);

        self::assertNull($this->lien(self::CODE));
        self::assertCount(1, $this->propositions());
    }

    /** F25-S09 : une ligne « jeu de base » rapprochée à la main vers une extension homonyme n'est pas reconnue. */
    public function testUnChoixDUnAutreTypeNeDonneQuUneProposition(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-autre-type@example.test');
        $jeu = $this->jeu('Zzcb Homonyme', extension: true);

        $this->importer($client, $token, [$this->ligne($jeu, 'Zzcb Homonyme')]);

        self::assertNull($this->lien(self::CODE));
        self::assertCount(1, $this->propositions());
    }

    /** F25-S10 : le membre retrouve ses propositions dans l'export de ses données. */
    public function testLExportDuCompteContientSesPropositions(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-export@example.test');
        $jeu = $this->jeu('Zzcb Export');
        $this->importer($client, $token, [$this->ligne($jeu, 'Autre titre')]);

        $export = $this->call($client, 'GET', '/api/user/export', null, $token);

        self::assertSame([self::CODE], array_column($export['barcodeProposals'], 'code'));
    }

    /** F25-S02 */
    public function testLImportDeLAssociationValideAussiUneLigneRapprocheeALaMain(): void
    {
        $client = static::createClient();
        $token = $this->admin($client, 'cb-admin@example.test');
        $jeu = $this->jeu('Zzcb Asso');

        $this->importer($client, $token, [$this->ligne($jeu, 'Titre introuvable')], 'association');

        self::assertSame(['game_id' => $jeu, 'source' => 'association'], $this->lien(self::CODE));
        self::assertSame([], $this->propositions());
    }

    /** F25-S04 */
    public function testSansCodeLImportResteInchange(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-sans@example.test');
        $jeu = $this->jeu('Zzcb Sans');

        $bilan = $this->importer($client, $token, [['gameId' => $jeu, 'rating' => 8]]);

        self::assertSame(['total' => 1, 'added' => 1, 'existing' => 0, 'rated' => 1, 'target' => 'me'], $bilan);
        self::assertSame(0, $this->compter('game_barcode'));
        self::assertSame([], $this->propositions());
    }

    /** F25-S05 */
    public function testUnMembreNeVisePasLAssociation(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-droits@example.test');
        $jeu = $this->jeu('Zzcb Droits');

        $this->importer($client, $token, [$this->ligne($jeu, 'Zzcb Droits')], 'association');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->compter('game_barcode'));
    }

    /** F25-S06 */
    public function testUnLienValideNEstJamaisRemplace(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'cb-conflit@example.test');
        $admin = $this->admin($client, 'cb-conflit-admin@example.test');
        $a = $this->jeu('Zzcb A');
        $b = $this->jeu('Zzcb B');
        $this->importer($client, $admin, [$this->ligne($a, 'Zzcb A')], 'association');

        $this->importer($client, $membre, [$this->ligne($b, 'Zzcb B')]);
        self::assertSame($a, $this->lien(self::CODE)['game_id'] ?? null);
        self::assertSame([['game_id' => $b, 'auteur' => 'cb-conflit@example.test']], $this->propositions());

        // Pas davantage par l'association : la proposition n'a alors pas d'auteur.
        static::getContainer()->get(Connection::class)->executeStatement('DELETE FROM barcode_proposal');
        $this->importer($client, $admin, [$this->ligne($b, 'Zzcb B')], 'association');
        self::assertSame($a, $this->lien(self::CODE)['game_id'] ?? null);
        self::assertSame([['game_id' => $b, 'auteur' => null]], $this->propositions());
    }

    /** Behind et Behind: Purple : l'association lie d'emblée un même code à deux jeux de l'envoi. */
    public function testLAssociationLieUnCodeASesDeuxJeux(): void
    {
        $client = static::createClient();
        $token = $this->admin($client, 'cb-double@example.test');
        $a = $this->jeu('Zzcb Double A');
        $b = $this->jeu('Zzcb Double B');

        $this->importer($client, $token, [$this->ligne($a, 'Zzcb Double A'), $this->ligne($b, 'Zzcb Double B')], 'association');

        self::assertSame(2, $this->compter('game_barcode'));
        self::assertSame([], $this->propositions());
    }

    /** Un membre ne valide rien quand son envoi porte le même code sur deux jeux. */
    public function testUnCodeSurDeuxJeuxDUnEnvoiDeMembreNeValideRien(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-double-membre@example.test');
        $a = $this->jeu('Zzcb Double MA');
        $b = $this->jeu('Zzcb Double MB');

        $this->importer($client, $token, [$this->ligne($a, 'Zzcb Double MA'), $this->ligne($b, 'Zzcb Double MB')], 'me');

        self::assertSame(0, $this->compter('game_barcode'));
        self::assertSame([$a, $b], array_column($this->propositions(), 'game_id'));
    }

    /** F25-S07 : un code porte plusieurs jeux, mais jamais deux fois le même. */
    public function testLaBasePermetPlusieursJeuxParCodeMaisPasDeDoublon(): void
    {
        static::createClient();
        $a = $this->jeu('Zzcb Unique A');
        $b = $this->jeu('Zzcb Unique B');
        $conn = static::getContainer()->get(Connection::class);
        $sql = "INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, 'admin')";
        $conn->executeStatement($sql, [self::CODE, $a]);
        $conn->executeStatement($sql, [self::CODE, $b]);

        $this->expectException(UniqueConstraintViolationException::class);
        $conn->executeStatement($sql, [self::CODE, $b]);
    }

    /** F25-S08 */
    public function testLeMemeImportRejoueNeDoubleRien(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-rejeu@example.test');
        $a = $this->jeu('Zzcb Rejeu');
        $envoi = [$this->ligne($a, 'Zzcb Rejeu'), $this->ligne($a, 'Autre titre', self::AUTRE_CODE)];

        $this->importer($client, $token, $envoi);
        $this->importer($client, $token, $envoi);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->compter('game_barcode'));
        self::assertCount(2, $this->propositions());
    }

    /** F25-S09 et critère « rapprochement à la main » */
    public function testUnJeuQuiNeCorrespondPasAuTitreNeDonneQuUneProposition(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-main@example.test');
        $choisi = $this->jeu('Zzcb Choisi');
        $this->jeu('Zzcb Reel');

        $this->importer($client, $token, [$this->ligne($choisi, 'Zzcb Reel')]);
        // Sans titre ni année, rien à rejouer.
        $this->importer($client, $token, [['gameId' => $choisi, 'codes' => [self::AUTRE_CODE]]]);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->compter('game_barcode'));
        self::assertSame([$choisi, $choisi], array_column($this->propositions(), 'game_id'));
        self::assertSame(['cb-main@example.test', 'cb-main@example.test'], array_column($this->propositions(), 'auteur'));
    }

    /** F25-S09 */
    public function testLaVingtEtUniemePropositionDuJourEstAbandonnee(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-plafond@example.test');
        $envoi = [];
        for ($i = 1; $i <= 21; ++$i) {
            $envoi[] = ['gameId' => $this->jeu('Zzcb Plafond '.$i), 'codes' => [$this->code($i)]];
        }

        $bilan = $this->importer($client, $token, $envoi);

        self::assertResponseIsSuccessful();
        self::assertSame(21, $bilan['added']);
        self::assertSame(20, $this->compter('barcode_proposal'));

        // L'association n'est pas plafonnée, et ses liens ne passent pas par les propositions.
        $admin = $this->admin($client, 'cb-plafond-admin@example.test');
        $this->importer($client, $admin, [$this->ligne($this->jeu('Zzcb Hors Plafond'), 'Zzcb Hors Plafond')], 'association');
        self::assertSame(1, $this->compter('game_barcode'));
    }

    /** F25-S09 */
    public function testOnzeCodesSontRefusesSansRienEcrire(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-onze@example.test');
        $jeu = $this->jeu('Zzcb Onze');

        $this->importer($client, $token, [['gameId' => $jeu, 'codes' => array_map($this->code(...), range(1, 11))]]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->compter('barcode_proposal'));
        self::assertSame(0, $this->compter('user_game WHERE game_id = '.$jeu));
    }

    /** Critère : un code à clé fausse n'est pas enregistré, la ligne est importée. */
    public function testUnCodeACleFausseEstIgnore(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-cle@example.test');
        $jeu = $this->jeu('Zzcb Cle');

        $bilan = $this->importer($client, $token, [['gameId' => $jeu, 'codes' => ['3760267990657', 'texte', 12], 'title' => 'Zzcb Cle', 'year' => 2020]]);

        self::assertSame(1, $bilan['added']);
        self::assertSame(0, $this->compter('game_barcode'));
        self::assertSame(0, $this->compter('barcode_proposal'));
    }

    /** F25-S10 */
    public function testLaSuppressionDuCompteEffaceLAuteurDeLaProposition(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'cb-suppr@example.test');
        $jeu = $this->jeu('Zzcb Suppr');
        $this->importer($client, $token, [$this->ligne($jeu, 'Autre titre')]);

        $this->call($client, 'DELETE', '/api/user/account', ['password' => 'mot-de-passe-solide'], $token);

        self::assertResponseIsSuccessful();
        self::assertSame([['game_id' => $jeu, 'auteur' => null]], $this->propositions());
        self::assertNull(static::getContainer()->get(Connection::class)->fetchOne('SELECT user_id FROM barcode_proposal'));
    }

    /** @return array<string, mixed> */
    private function ligne(int $jeu, string $titre, string $code = self::CODE): array
    {
        return ['gameId' => $jeu, 'codes' => [$code], 'title' => $titre, 'subtitle' => '', 'year' => 2020];
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    private function importer(KernelBrowser $client, string $token, array $items, string $cible = 'me'): array
    {
        return $this->call($client, 'POST', '/api/myludo/import', ['items' => $items, 'target' => $cible], $token);
    }

    private function admin(KernelBrowser $client, string $email): string
    {
        $token = $this->register($client, $email);
        static::getContainer()->get(Connection::class)->executeStatement('UPDATE app_user SET is_admin = true WHERE email = ?', [$email]);

        return $token;
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, ?, '[]', NOW())",
            ['zzcb'.substr(md5($nom), 0, 12), $nom, $extension ? 't' : 'f'],
        );

        return (int) $conn->lastInsertId();
    }

    /** EAN-13 à clé exacte, distinct pour chaque rang. */
    private function code(int $rang): string
    {
        $base = \sprintf('200%09d', $rang);
        $somme = 0;
        foreach (str_split($base) as $i => $chiffre) {
            $somme += (int) $chiffre * (0 === $i % 2 ? 1 : 3);
        }

        return $base.((10 - $somme % 10) % 10);
    }

    /** @return array{game_id: int, source: string}|null */
    private function lien(string $code): ?array
    {
        return static::getContainer()->get(Connection::class)
            ->fetchAssociative('SELECT game_id, source FROM game_barcode WHERE code = ?', [$code]) ?: null;
    }

    /** @return list<array{game_id: int, auteur: ?string}> */
    private function propositions(): array
    {
        return static::getContainer()->get(Connection::class)->fetchAllAssociative(
            'SELECT p.game_id, u.email AS auteur FROM barcode_proposal p LEFT JOIN app_user u ON u.id = p.user_id ORDER BY p.game_id, p.id',
        );
    }

    private function compter(string $source): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM '.$source);
    }
}
