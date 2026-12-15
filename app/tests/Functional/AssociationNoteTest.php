<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** F15 : mot de l'asso. */
final class AssociationNoteTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function animateur(KernelBrowser $client, string $email = 'anim-note@example.test'): string
    {
        $token = $this->register($client, $email);
        $this->conn()->executeStatement('UPDATE app_user SET is_animator = TRUE WHERE email = ?', [$email]);

        return $token;
    }

    private function jeu(string $nom, bool $extension = false): int
    {
        $this->conn()->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               is_expansion, action_verbs, audience_families, expansion_bgg_ids, created_at)
             VALUES (?, ?, 2, 4, 45, 2.0, '[]', '[\"Dice Rolling\"]', ?, '[\"tuiles\"]', '[]', '[]', NOW())",
            ['zn'.md5($nom), $nom, $extension ? 'true' : 'false'],
        );

        return (int) $this->conn()->fetchOne('SELECT id FROM game WHERE name = ?', [$nom]);
    }

    // F15-S01 : un animateur enregistre, modifie, et un membre voit le mot sur la fiche
    public function testAnimateurEnregistreEtMembreLit(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $membre = $this->register($client, 'membre-note@example.test');
        $id = $this->jeu('Zznote Nominal');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => '  Notre coup de cœur.  '], $anim);
        self::assertResponseStatusCodeSame(200);
        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 'Encore mieux à six.'], $anim);
        self::assertResponseStatusCodeSame(200);

        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $membre);
        self::assertSame('Encore mieux à six.', $fiche['associationNote']);
    }

    // F15-S01 : l'espace est rogné
    public function testLesEspacesSontRognes(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Rogne');

        $rep = $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => "  Bien.\n "], $anim);

        self::assertSame('Bien.', $rep['associationNote']);
    }

    // F15-S02 : un membre ordinaire reçoit 403, rien n'est écrit
    public function testMembreOrdinaireRecoit403(): void
    {
        $client = static::createClient();
        $membre = $this->register($client, 'membre-403@example.test');
        $id = $this->jeu('Zznote Droits');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 'Intrus'], $membre);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->conn()->fetchOne('SELECT association_note FROM game WHERE id = ?', [$id]) ?: null);
    }

    // F15-S02 : un administrateur passe la garde
    public function testAdministrateurPeutEcrire(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'admin-note@example.test');
        $this->conn()->executeStatement('UPDATE app_user SET is_admin = TRUE WHERE email = ?', ['admin-note@example.test']);
        $id = $this->jeu('Zznote Admin');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 'Admin'], $token);

        self::assertResponseStatusCodeSame(200);
    }

    // F15-S03 : 280 caractères acceptés, 281 refusés
    public function testLimite280Et281(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Limite');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => str_repeat('é', 280)], $anim);
        self::assertResponseStatusCodeSame(200);

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => str_repeat('é', 281)], $anim);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(280, (int) $this->conn()->fetchOne('SELECT char_length(association_note) FROM game WHERE id = ?', [$id]));
    }

    // F15-S04 : la base refuse 281 caractères
    public function testLaBaseRefuse281Caracteres(): void
    {
        static::createClient();
        $id = $this->jeu('Zznote Base');

        $this->conn()->executeStatement('UPDATE game SET association_note = ? WHERE id = ?', [str_repeat('a', 280), $id]);
        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/game_association_note_len/');
        $this->conn()->executeStatement('UPDATE game SET association_note = ? WHERE id = ?', [str_repeat('a', 281), $id]);
    }

    // F15-S05 : le HTML reste du texte, renvoyé tel quel
    public function testLeHtmlEstConserveCommeTexte(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Abus');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => '<script>alert(1)</script><b>x</b>'], $anim);
        $fiche = $this->call($client, 'GET', "/api/games/$id", token: $anim);

        self::assertSame('<script>alert(1)</script><b>x</b>', $fiche['associationNote']);
    }

    // F15-S06 : vidé ou null, le champ est null
    public function testSuppressionParChaineVideOuNull(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Vide');

        foreach (['', '   ', null] as $vide) {
            $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 'Un mot'], $anim);
            $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => $vide], $anim);
            self::assertResponseStatusCodeSame(200);
            $fiche = $this->call($client, 'GET', "/api/games/$id", token: $anim);
            self::assertNull($fiche['associationNote']);
        }
    }

    // F15-S07 : refusé sur une extension
    public function testRefuseSurUneExtension(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Extension', true);

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 'Non'], $anim);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->conn()->fetchOne('SELECT association_note FROM game WHERE id = ?', [$id]) ?: null);
    }

    // Corps invalide et jeu inconnu
    public function testCorpsInvalideEtJeuInconnu(): void
    {
        $client = static::createClient();
        $anim = $this->animateur($client);
        $id = $this->jeu('Zznote Erreurs');

        $this->call($client, 'PUT', "/api/games/$id/association-note", ['note' => 12], $anim);
        self::assertResponseStatusCodeSame(422);
        $this->call($client, 'PUT', '/api/games/999999999/association-note', ['note' => 'x'], $anim);
        self::assertResponseStatusCodeSame(404);
    }
}
