<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mime\Email;

/**
 * F12 : revérification nocturne des adhésions. edj est simulé (MockHttpClient) : aucun appel réel.
 */
final class MembershipReverifyTest extends ApiTestCase
{
    private const COMMANDE = 'app:membership:reverify';

    /** @var list<array{url: string, body: string}> */
    private array $appelsEdj = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mode('adhesion');
    }

    protected function tearDown(): void
    {
        $this->mode('libre');
        parent::tearDown();
    }

    private function mode(string $mode): void
    {
        $_SERVER['REGISTRATION_MODE'] = $_ENV['REGISTRATION_MODE'] = $mode;
    }

    private function jour(string $decalage): string
    {
        return (new \DateTimeImmutable('today'))->modify($decalage)->format('Y-m-d');
    }

    /** @param callable(string): MockResponse $reponse reçoit le corps de la requête */
    private function edj(KernelBrowser $client, callable $reponse): void
    {
        $client->getKernel()->shutdown();
        $client->getKernel()->boot();
        $client->disableReboot();
        static::getContainer()->set('test.edj_http_client', new MockHttpClient(function (string $method, string $url, array $options) use ($reponse): MockResponse {
            $this->appelsEdj[] = ['url' => $url, 'body' => (string) $options['body']];

            return $reponse((string) $options['body']);
        }));
    }

    private function actifJusquau(string $date): MockResponse
    {
        return new MockResponse(json_encode(['actif' => true, 'jusqu_au' => $date]));
    }

    private function inactif(): MockResponse
    {
        return new MockResponse(json_encode(['actif' => false]));
    }

    private function panne(): MockResponse
    {
        throw new TransportException('edj coupé');
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /**
     * Compte créé en mode libre, puis rattaché par SQL à un numéro et une fin de saison.
     *
     * @return string jeton de session
     */
    private function adherent(KernelBrowser $client, string $email, string $numero, string $fin, string $role = 'member', bool $admin = false, bool $dispense = false): string
    {
        $this->mode('libre');
        $token = $this->register($client, $email);
        $this->mode('adhesion');
        $this->db()->executeStatement(
            'UPDATE app_user SET membership_number = ?, membership_valid_until = ?, role = ?, is_admin = ?, membership_exempt = ? WHERE email = ?',
            [$numero, $fin, $role, $admin, $dispense, $email],
            [Types::STRING, Types::STRING, Types::STRING, Types::BOOLEAN, Types::BOOLEAN, Types::STRING],
        );

        return $token;
    }

    /** @return array<string, mixed> */
    private function compte(string $email): array
    {
        return $this->db()->fetchAssociative('SELECT membership_number, membership_valid_until, membership_expired FROM app_user WHERE email = ?', [$email]);
    }

    /** Lance la commande comme le worker (événements de console : le journal des tâches est écrit). */
    private function passer(): int
    {
        $application = new Application(static::getContainer()->get('kernel'));
        $application->setAutoExit(false);
        $testeur = new ApplicationTester($application);

        return $testeur->run(['command' => self::COMMANDE, '--pause' => '0']);
    }

    private function nettoyerJournal(): void
    {
        $this->db()->executeStatement('DELETE FROM job_run WHERE command = ?', [self::COMMANDE]);
    }

    // --- F12-S01 : nominal

    public function testF12S01UneAdhesionRenouvelleeRepousseLaDateDeFin(): void
    {
        $client = static::createClient();
        $this->adherent($client, 'renouvele@example.test', 'EDJ-0101', $this->jour('+2 days'));
        $nouvelle = $this->jour('+1 year');
        $this->edj($client, fn () => $this->actifJusquau($nouvelle));

        self::assertSame(0, $this->passer());

        $compte = $this->compte('renouvele@example.test');
        self::assertSame($nouvelle, $compte['membership_valid_until']);
        self::assertFalse($compte['membership_expired']);
        // Contrat F10 : appel `statut`, numéro seul.
        self::assertCount(1, $this->appelsEdj);
        self::assertSame('http://edj.test/api/aqoj/adhesion/statut', $this->appelsEdj[0]['url']);
        self::assertSame(['numero' => 'EDJ-0101'], json_decode($this->appelsEdj[0]['body'], true));
    }

    public function testF12S01UnCompteLoinDeLEcheanceNEstPasInterroge(): void
    {
        $client = static::createClient();
        $this->adherent($client, 'loin@example.test', 'EDJ-0102', $this->jour('+60 days'));
        $this->edj($client, fn () => $this->actifJusquau($this->jour('+1 year')));

        $this->passer();

        self::assertCount(0, $this->appelsEdj);
    }

    // --- F12-S02 : non renouvelée, délai dépassé

    public function testF12S02UneAdhesionNonRenouvelleeApresLeDelaiBloqueSansRienSupprimer(): void
    {
        $client = static::createClient();
        $token = $this->adherent($client, 'expire@example.test', 'EDJ-0103', $this->jour('-8 days'));
        $this->edj($client, fn () => $this->inactif());

        $this->passer();

        $compte = $this->compte('expire@example.test');
        self::assertTrue($compte['membership_expired']);
        // Rien n'est supprimé : numéro et date conservés.
        self::assertSame('EDJ-0103', $compte['membership_number']);
        self::assertSame($this->jour('-8 days'), $compte['membership_valid_until']);
        $refus = $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('adhesion_requise', $refus['code']);
        self::assertTrue($refus['expired']);
        self::assertStringContainsString("Votre adhésion n'est plus à jour", $refus['error']);
        // La session reste utilisable pour se réactiver.
        $moi = $this->call($client, 'GET', '/api/auth/me', token: $token);
        self::assertResponseIsSuccessful();
        self::assertTrue($moi['membershipExpired']);
    }

    // --- F12-S03 : limites

    public function testF12S03UneAdhesionNonRenouvelleeDansLeDelaiResteActive(): void
    {
        $client = static::createClient();
        $this->adherent($client, 'echu@example.test', 'EDJ-0104', $this->jour('-7 days'));
        $this->adherent($client, 'avenir@example.test', 'EDJ-0105', $this->jour('+3 days'));
        $this->edj($client, fn () => $this->inactif());

        $this->passer();

        self::assertCount(2, $this->appelsEdj);
        self::assertFalse($this->compte('echu@example.test')['membership_expired']);
        self::assertFalse($this->compte('avenir@example.test')['membership_expired']);
    }

    // --- F12-S04 : edj indisponible

    public function testF12S04EdjCoupeNeModifieAucunCompteEtAlerteALaTroisiemeNuit(): void
    {
        $client = static::createClient();
        $this->nettoyerJournal();
        $this->adherent($client, 'panne@example.test', 'EDJ-0106', $this->jour('-30 days'));
        $this->edj($client, fn () => $this->panne());

        $this->passer();
        $this->passer();
        self::assertSame(0, $this->alertes());
        $this->passer();

        $compte = $this->compte('panne@example.test');
        self::assertFalse($compte['membership_expired']);
        self::assertSame($this->jour('-30 days'), $compte['membership_valid_until']);
        self::assertSame(1, $this->alertes());
        $this->nettoyerJournal();
    }

    public function testF12S04UneNuitReussieRemetLeCompteurAZero(): void
    {
        $client = static::createClient();
        $this->nettoyerJournal();
        $this->adherent($client, 'reprise@example.test', 'EDJ-0107', $this->jour('+1 day'));
        $reponses = [$this->panne(...), $this->panne(...), fn (): MockResponse => $this->actifJusquau($this->jour('+1 year')), $this->panne(...)];
        $this->edj($client, static function () use (&$reponses): MockResponse {
            return array_shift($reponses)();
        });

        $this->passer();
        $this->passer();
        $this->passer();
        $this->db()->executeStatement("UPDATE app_user SET membership_valid_until = CURRENT_DATE WHERE email = 'reprise@example.test'");
        $this->passer();

        self::assertSame(0, $this->alertes());
        $this->nettoyerJournal();
    }

    private function alertes(): int
    {
        return \count(array_filter(self::getMailerMessages(), static fn ($m): bool => $m instanceof Email && str_contains((string) $m->getSubject(), '[aqoj] Alerte')));
    }

    // --- F12-S05 : droits

    public function testF12S05LesComptesDispensesNeSontJamaisTouches(): void
    {
        $client = static::createClient();
        $this->adherent($client, 'vip@example.test', 'EDJ-0111', $this->jour('-30 days'), role: 'vip');
        $this->adherent($client, 'admin@example.test', 'EDJ-0112', $this->jour('-30 days'), admin: true);
        $this->adherent($client, 'dispense@example.test', 'EDJ-0113', $this->jour('-30 days'), dispense: true);
        $this->edj($client, fn () => $this->inactif());

        $this->passer();

        self::assertCount(0, $this->appelsEdj);
        foreach (['vip', 'admin', 'dispense'] as $nom) {
            $compte = $this->compte($nom.'@example.test');
            self::assertFalse($compte['membership_expired']);
            self::assertSame($this->jour('-30 days'), $compte['membership_valid_until']);
        }
    }

    public function testF12S05HorModeAdhesionLaTacheNeFaitRien(): void
    {
        $client = static::createClient();
        $this->adherent($client, 'libre@example.test', 'EDJ-0114', $this->jour('-30 days'));
        $this->mode('libre');
        $this->edj($client, fn () => $this->inactif());

        $this->passer();

        self::assertCount(0, $this->appelsEdj);
        self::assertFalse($this->compte('libre@example.test')['membership_expired']);
    }

    // --- F12-S06 : réactivation

    public function testF12S06UnCompteExpireRetrouveLAccesAvecUneAdhesionAJour(): void
    {
        $client = static::createClient();
        $token = $this->adherent($client, 'retour@example.test', 'EDJ-0115', $this->jour('-8 days'));
        $this->db()->executeStatement("UPDATE app_user SET membership_expired = TRUE WHERE email = 'retour@example.test'");
        $nouvelle = $this->jour('+1 year');
        $this->edj($client, fn () => $this->actifJusquau($nouvelle));
        $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseStatusCodeSame(403);

        // Même numéro : le compte n'est pas « déjà pris » par lui-même.
        $user = $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0115', 'membershipEmail' => 'adhesion@example.test'], $token);

        self::assertResponseIsSuccessful();
        self::assertFalse($user['membershipExpired']);
        self::assertSame($nouvelle, $user['membershipValidUntil']);
        $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseIsSuccessful();
    }

    // --- F12-S07 : le journal ne garde que des compteurs

    public function testF12S07LeJournalDesTachesNeContientQueDesCompteurs(): void
    {
        $client = static::createClient();
        $this->nettoyerJournal();
        $this->adherent($client, 'journal1@example.test', 'EDJ-0121', $this->jour('+1 day'));
        $this->adherent($client, 'journal2@example.test', 'EDJ-0122', $this->jour('-9 days'));
        $this->adherent($client, 'journal3@example.test', 'EDJ-0123', $this->jour('-1 day'));
        $this->edj($client, fn (string $corps) => str_contains($corps, 'EDJ-0121') ? $this->actifJusquau($this->jour('+1 year')) : $this->inactif());

        $this->passer();

        $ligne = $this->db()->fetchAssociative('SELECT status, arguments, metrics, error FROM job_run WHERE command = ?', [self::COMMANDE]);
        self::assertSame('success', $ligne['status']);
        $metrics = json_decode($ligne['metrics'], true);
        self::assertSame(3, $metrics['verifies']);
        self::assertSame(1, $metrics['prolonges']);
        self::assertSame(1, $metrics['expires']);
        self::assertSame(1, $metrics['tolerees']);
        self::assertSame(0, $metrics['erreurs']);
        $brut = $ligne['arguments'].$ligne['metrics'].$ligne['error'];
        self::assertStringNotContainsString('EDJ-', $brut);
        self::assertStringNotContainsString('@', $brut);
        $this->nettoyerJournal();
    }
}
