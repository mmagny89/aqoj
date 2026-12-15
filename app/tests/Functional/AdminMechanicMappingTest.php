<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class AdminMechanicMappingTest extends ApiTestCase
{
    // Critère : les mécaniques connues ont un verbe, un attribut ou « neutre » explicite
    public function testLaTableInitialeEstPosee(): void
    {
        $connection = static::getContainer()->get(Connection::class);

        $total = (int) $connection->fetchOne('SELECT COUNT(*) FROM mechanic_mapping');
        $verbes = (int) $connection->fetchOne('SELECT COUNT(*) FROM mechanic_mapping WHERE action IS NOT NULL');
        $attributs = (int) $connection->fetchOne('SELECT COUNT(*) FROM mechanic_mapping WHERE attribute IS NOT NULL');

        self::assertSame(214, $total);
        self::assertGreaterThan(100, $verbes);
        self::assertSame(8, $attributs);
        self::assertSame('ouvriers', $connection->fetchOne("SELECT action FROM mechanic_mapping WHERE bgg_mechanic = 'Worker Placement'"));
        self::assertSame('solo', $connection->fetchOne("SELECT attribute FROM mechanic_mapping WHERE bgg_mechanic = 'Solo / Solitaire Game'"));
        self::assertNull($connection->fetchOne("SELECT action FROM mechanic_mapping WHERE bgg_mechanic = 'Semi-Cooperative Game'"));
        self::assertSame('encheres', $connection->fetchOne("SELECT action FROM mechanic_mapping WHERE bgg_mechanic = 'Turn Order: Auction'"));

        // Neutres explicites : présentes dans la table, donc pas « à classer », et sans verbe.
        foreach (['Force Commitment', 'Handicaps'] as $neutre) {
            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM mechanic_mapping WHERE bgg_mechanic = ? AND action IS NULL AND attribute IS NULL', [$neutre]));
        }
    }

    // Critère : aucune clé Engelstein dans la table
    public function testLaColonneEngelsteinAEteSupprimee(): void
    {
        $colonnes = static::getContainer()->get(Connection::class)
            ->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_name = 'mechanic_mapping'");

        self::assertNotContains('engelstein_family', $colonnes);
        self::assertNotContains('is_central_capable', $colonnes);
        self::assertContains('action', $colonnes);
    }

    // F04-S05
    public function testUneCleDeVerbeHorsListeEstRefuseeParLaBase(): void
    {
        $connection = static::getContainer()->get(Connection::class);

        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('chk_mechanic_mapping_action');
        $connection->executeStatement("INSERT INTO mechanic_mapping (bgg_mechanic, action) VALUES ('Zz Test', 'worker_placement')");
    }

    // F04-S05 (validation côté API)
    public function testUnVerbeHorsListeEstRefuseParLApi(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);

        $this->call($client, 'POST', '/api/admin/mechanic-mappings', ['bggMechanic' => 'Zz Test', 'action' => 'worker_placement'], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call($client, 'POST', '/api/admin/mechanic-mappings', ['bggMechanic' => 'Zz Test', 'action' => 'ouvriers', 'attribute' => 'solo'], $token);
        self::assertResponseStatusCodeSame(422);
    }

    // F04-S03 : une mécanique absente de la table est listée « à classer », en tête, sans rien changer
    public function testUneMecaniqueAbsenteApparaitEnTeteDeLaListeAClasser(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO game (bgg_id, name, source, created_at, categories, mechanics) VALUES (990401, 'Zzverbe', 'bgg_csv', NOW(), '[]', '[\"Zz Mecanique Inconnue\", \"Worker Placement\"]')"
        );

        $body = $this->call($client, 'GET', '/api/admin/mechanic-mappings', token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame('Zz Mecanique Inconnue', $body['items'][0]['bggMechanic']);
        self::assertTrue($body['items'][0]['toClassify']);
        self::assertSame(1, $body['items'][0]['gameCount']);
        $ouvriers = array_values(array_filter($body['items'], static fn (array $i): bool => 'Worker Placement' === $i['bggMechanic']))[0];
        self::assertFalse($ouvriers['toClassify']);
        self::assertSame('ouvriers', $ouvriers['action']);
        self::assertGreaterThanOrEqual(1, $ouvriers['gameCount']);
        self::assertSame('placer ses ouvriers', $body['verbs']['ouvriers']['label']);
        self::assertTrue($body['verbs']['ouvriers']['structurant']);
        self::assertFalse($body['verbs']['tuiles']['structurant']);
    }

    // F04-S06 : même PUT deux fois, même résultat
    public function testLeMemePutDeuxFoisNAPasDEffetDeBord(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        $id = $this->call($client, 'POST', '/api/admin/mechanic-mappings', ['bggMechanic' => 'Zz Test', 'action' => 'chance'], $token)['id'];

        $premier = $this->call($client, 'PUT', '/api/admin/mechanic-mappings/'.$id, ['action' => 'bluff'], $token);
        $second = $this->call($client, 'PUT', '/api/admin/mechanic-mappings/'.$id, ['action' => 'bluff'], $token);

        self::assertResponseIsSuccessful();
        self::assertSame($premier, $second);
        self::assertSame('bluff', $second['action']);
        self::assertSame(1, (int) static::getContainer()->get(Connection::class)->fetchOne("SELECT COUNT(*) FROM mechanic_mapping WHERE bgg_mechanic = 'Zz Test'"));
    }

    public function testUnPutSansClassementLaisseLeVerbeIntact(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);
        $id = $this->call($client, 'POST', '/api/admin/mechanic-mappings', ['bggMechanic' => 'Zz Intact', 'action' => 'chance'], $token)['id'];

        $reponse = $this->call($client, 'PUT', '/api/admin/mechanic-mappings/'.$id, ['description' => 'note'], $token);

        self::assertResponseIsSuccessful();
        self::assertSame('chance', $reponse['action']);
    }

    // F04-S04 : droits sur PUT (le garde générique est AdminRoutesGuardTest)
    public function testLePutAdminRefuseLAnonymeEtLeJoueur(): void
    {
        $client = static::createClient();
        $joueur = $this->register($client, 'joueur-verbes@example.test');

        $this->call($client, 'PUT', '/api/admin/mechanic-mappings/1', ['action' => 'bluff']);
        self::assertResponseStatusCodeSame(401);

        $this->call($client, 'PUT', '/api/admin/mechanic-mappings/1', ['action' => 'bluff'], $joueur);
        self::assertResponseStatusCodeSame(403);
    }

    // Critère : aucune clé Engelstein dans l'API
    public function testLApiNExposePlusDeCleEngelstein(): void
    {
        $client = static::createClient();
        $token = $this->adminToken($client);

        $this->call($client, 'GET', '/api/admin/mechanic-mappings', token: $token);

        self::assertStringNotContainsStringIgnoringCase('engelstein', $client->getResponse()->getContent());
        self::assertStringNotContainsString('worker_placement', $client->getResponse()->getContent());
    }

    private function adminToken(KernelBrowser $client): string
    {
        $token = $this->register($client, 'admin-verbes@example.test');
        static::getContainer()->get(Connection::class)->executeStatement("UPDATE app_user SET is_admin = TRUE WHERE email = 'admin-verbes@example.test'");

        return $token;
    }
}
