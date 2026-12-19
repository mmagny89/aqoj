<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\InvitationCode;
use App\Enum\UserRole;
use App\Repository\InvitationCodeRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * F11 : inscription réservée aux adhérents. edj est simulé (MockHttpClient) : aucun appel réel.
 */
final class MembershipTest extends ApiTestCase
{
    private const MESSAGE_REFUS = "Numéro, e-mail ou adhésion non valides. Voir avec l'association.";
    private const MESSAGE_PANNE = 'Vérification momentanément impossible, réessayez plus tard.';
    private const EMAIL_ADHESION = 'adhesion-secrete@example.test';

    /** @var list<array{method: string, url: string, body: string, headers: array<string, string>}> */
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

    private function fin(): string
    {
        return (new \DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
    }

    /** @param callable(array<string, mixed>): MockResponse|null $reponse */
    private function edj(KernelBrowser $client, ?callable $reponse = null): void
    {
        // Conteneur neuf, pour relire REGISTRATION_MODE (un service déjà construit garde l'ancien mode).
        $client->getKernel()->shutdown();
        $client->getKernel()->boot();
        $client->disableReboot();
        $reponse ??= fn (): MockResponse => $this->actif();
        static::getContainer()->set('test.edj_http_client', new MockHttpClient(function (string $method, string $url, array $options) use ($reponse): MockResponse {
            $headers = [];
            foreach ($options['headers'] ?? [] as $ligne) {
                [$nom, $valeur] = explode(': ', (string) $ligne, 2);
                $headers[strtolower($nom)] = $valeur;
            }
            $this->appelsEdj[] = ['method' => $method, 'url' => $url, 'body' => (string) $options['body'], 'headers' => $headers];

            return $reponse($options);
        }));
    }

    private function actif(): MockResponse
    {
        return new MockResponse(json_encode(['actif' => true, 'jusqu_au' => $this->fin()]), ['response_headers' => ['content-type' => 'application/json']]);
    }

    private function inactif(): MockResponse
    {
        return new MockResponse(json_encode(['actif' => false]));
    }

    /** @return array<string, mixed> */
    private function inscrire(KernelBrowser $client, string $email, string $numero = 'EDJ-0012', ?string $emailAdhesion = self::EMAIL_ADHESION, ?string $code = null): array
    {
        return $this->call($client, 'POST', '/api/auth/register', array_filter([
            'email' => $email,
            'password' => 'mot-de-passe-solide',
            'displayName' => 'Camille',
            'membershipNumber' => $numero,
            'membershipEmail' => $emailAdhesion,
            'code' => $code,
        ], static fn ($v) => null !== $v));
    }

    private function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function nbComptes(string $email): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM app_user WHERE email = ?', [$email]);
    }

    private function creerCode(UserRole $role = UserRole::Member, bool $dispense = false): string
    {
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $code = (new InvitationCode(static::getContainer()->get(InvitationCodeRepository::class)->generateCode(), 'Test', $role, 3))->setDispenseAdhesion($dispense);
        $em->persist($code);
        $em->flush();
        $valeur = $code->getCode();
        static::ensureKernelShutdown();

        return $valeur;
    }

    private function usages(string $code): int
    {
        return (int) $this->db()->fetchOne('SELECT used_count FROM invitation_code WHERE code = ?', [$code]);
    }

    /** Compte créé en mode libre puis ramené en mode adhésion : un compte « existant » sans numéro. */
    private function compteExistant(KernelBrowser $client, string $email): string
    {
        $this->mode('libre');
        $token = $this->register($client, $email);
        $this->mode('adhesion');

        return $token;
    }

    // --- F11-S01 : nominal

    public function testF11S01UnCoupleValideCreeLeCompteAvecNumeroEtDateDeFin(): void
    {
        $client = static::createClient();
        $this->edj($client);

        $reponse = $this->inscrire($client, 'adherent@example.test', 'edj 12');

        self::assertResponseStatusCodeSame(201);
        self::assertTrue($reponse['verificationRequired']);
        $ligne = $this->db()->fetchAssociative("SELECT role, membership_number, membership_valid_until, membership_exempt FROM app_user WHERE email = 'adherent@example.test'");
        self::assertSame(['role' => 'member', 'membership_number' => 'EDJ-0012', 'membership_valid_until' => $this->fin(), 'membership_exempt' => false], $ligne);
        // E-mail de vérification envoyé comme aujourd'hui.
        $this->assertCourriers(1);
    }

    public function testF11S01LAppelAEdjEstSigneSelonLeContrat(): void
    {
        $client = static::createClient();
        $this->edj($client);

        $this->inscrire($client, 'signe@example.test');

        self::assertCount(1, $this->appelsEdj);
        $appel = $this->appelsEdj[0];
        self::assertSame('POST', $appel['method']);
        self::assertSame('http://edj.test/api/aqoj/adhesion/verifier', $appel['url']);
        self::assertSame(['numero' => 'EDJ-0012', 'email' => self::EMAIL_ADHESION], json_decode($appel['body'], true));
        $horodatage = $appel['headers']['x-aqoj-horodatage'];
        self::assertLessThan(5, abs(time() - (int) $horodatage));
        self::assertSame(hash_hmac('sha256', $horodatage."\n".$appel['body'], 'secret-de-test-edj'), $appel['headers']['x-aqoj-signature']);
    }

    // --- F11-S02 : abus, une seule réponse négative

    public function testF11S02UnCoupleInactifDonneUnMessageUniqueEtAucunCompte(): void
    {
        $client = static::createClient();
        $this->edj($client, fn () => $this->inactif());

        $reponse = $this->inscrire($client, 'refuse@example.test');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        self::assertSame(0, $this->nbComptes('refuse@example.test'));
    }

    public function testF11S02UneAdhesionExpireeOuUnNumeroIllisibleDonneLeMemeMessage(): void
    {
        $client = static::createClient();
        // « actif » mais fin de saison passée : on n'ouvre rien.
        $this->edj($client, static fn () => new MockResponse(json_encode(['actif' => true, 'jusqu_au' => '2020-09-30'])));

        $expire = $this->inscrire($client, 'expire@example.test');
        $illisible = $this->inscrire($client, 'illisible@example.test', 'pas-un-numero');
        $sansEmail = $this->inscrire($client, 'sansmail@example.test', 'EDJ-0012', '');
        $sansChamps = $this->call($client, 'POST', '/api/auth/register', ['email' => 'rien@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille']);

        foreach ([$expire, $illisible, $sansEmail, $sansChamps] as $reponse) {
            self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        }
        self::assertSame(0, $this->nbComptes('expire@example.test') + $this->nbComptes('illisible@example.test') + $this->nbComptes('sansmail@example.test') + $this->nbComptes('rien@example.test'));
        // Numéro illisible et champs vides : edj n'est même pas interrogé.
        self::assertCount(1, $this->appelsEdj);
    }

    // --- F11-S03 : un numéro = un compte

    public function testF11S03UnNumeroDejaRattacheRecoitLeMemeMessage(): void
    {
        $client = static::createClient();
        $this->edj($client);
        $this->inscrire($client, 'premier@example.test');
        self::assertResponseStatusCodeSame(201);

        $reponse = $this->inscrire($client, 'second@example.test', 'EDJ-0012');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        self::assertSame(0, $this->nbComptes('second@example.test'));
        // Le second n'a pas coûté d'appel à edj.
        self::assertCount(1, $this->appelsEdj);
    }

    public function testF11S03LIndexUniqueTientEnBase(): void
    {
        static::bootKernel();
        $db = $this->db();
        $db->executeStatement("INSERT INTO app_user (email, password_hash, membership_number, created_at) VALUES ('a@example.test', 'x', 'EDJ-0777', NOW())");

        $this->expectException(UniqueConstraintViolationException::class);
        $db->executeStatement("INSERT INTO app_user (email, password_hash, membership_number, created_at) VALUES ('b@example.test', 'x', 'EDJ-0777', NOW())");
    }

    public function testF11S03UnNumeroPrisEnConcurrenceEstRefuseSansCreerLeCompte(): void
    {
        $client = static::createClient();
        // Pendant l'appel à edj, un autre compte prend le numéro : seul l'index unique peut l'arrêter.
        $this->edj($client, function (): MockResponse {
            $this->db()->executeStatement("INSERT INTO app_user (email, password_hash, membership_number, created_at) VALUES ('concurrent@example.test', 'x', 'EDJ-0012', NOW())");

            return $this->actif();
        });

        $reponse = $this->inscrire($client, 'perdant@example.test');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        self::assertSame(0, $this->nbComptes('perdant@example.test'));
    }

    // --- F11-S04 : edj indisponible

    /** @return iterable<string, array{callable(): MockResponse}> */
    public static function pannes(): iterable
    {
        yield 'erreur 500' => [static fn () => new MockResponse('', ['http_code' => 500])];
        yield 'secret absent côté edj (404)' => [static fn () => new MockResponse('{}', ['http_code' => 404])];
        yield 'signature refusée (401)' => [static fn () => new MockResponse('{}', ['http_code' => 401])];
        yield 'plafond d\'edj (429)' => [static fn () => new MockResponse('{}', ['http_code' => 429])];
        yield 'corps invalide (400)' => [static fn () => new MockResponse('{}', ['http_code' => 400])];
        yield 'réponse illisible' => [static fn () => new MockResponse('pas du json')];
        yield 'réponse sans actif' => [static fn () => new MockResponse('{"jusqu_au":"2030-09-30"}')];
        yield 'actif sans date' => [static fn () => new MockResponse('{"actif":true}')];
        yield 'délai dépassé' => [static fn () => throw new TransportException('Idle timeout reached')];
    }

    /** @param callable(): MockResponse $panne */
    #[DataProvider('pannes')]
    public function testF11S04EdjEnErreurNeCreeRienEtNeConsommeAucunCode(callable $panne): void
    {
        $code = $this->creerCode();
        $client = static::createClient();
        $this->edj($client, static fn () => $panne());

        $reponse = $this->inscrire($client, 'panne@example.test', code: $code);

        self::assertResponseStatusCodeSame(503);
        self::assertSame(self::MESSAGE_PANNE, $reponse['error']);
        self::assertSame(0, $this->nbComptes('panne@example.test'));
        self::assertSame(0, $this->usages($code));
    }

    public function testF11S04SansConfigurationEdjLInscriptionEstIndisponible(): void
    {
        // Le client n'a ni adresse ni secret : jamais d'appel, jamais de compte.
        $client = new \App\Membership\AdhesionClient(new MockHttpClient(), '', '', new \Psr\Log\NullLogger());

        $this->expectException(\App\Membership\AdhesionUnavailableException::class);
        $client->verify('EDJ-0012', 'a@example.test');
    }

    // --- F11-S05 : code d'invitation

    public function testF11S05UnCodeAvecDispenseInscritSansAdhesionNiAppelAEdj(): void
    {
        $code = $this->creerCode(UserRole::Member, dispense: true);
        $client = static::createClient();
        $this->edj($client);

        $this->call($client, 'POST', '/api/auth/register', ['email' => 'dispense@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille', 'code' => $code]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->appelsEdj);
        $ligne = $this->db()->fetchAssociative("SELECT membership_number, membership_exempt FROM app_user WHERE email = 'dispense@example.test'");
        self::assertSame(['membership_number' => null, 'membership_exempt' => true], $ligne);
        self::assertSame(1, $this->usages($code));
    }

    public function testF11S05UnCodeSansDispenseExigeUneAdhesionEtNEstPasUse(): void
    {
        $code = $this->creerCode();
        $client = static::createClient();
        $this->edj($client);

        $reponse = $this->call($client, 'POST', '/api/auth/register', ['email' => 'sans@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille', 'code' => $code]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        self::assertSame(0, $this->nbComptes('sans@example.test'));
        self::assertSame(0, $this->usages($code));

        // Avec une adhésion valide, le même code ouvre le compte (rôle du code, usage consommé).
        $this->inscrire($client, 'avec@example.test', code: $code);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->usages($code));
    }

    public function testF11S05UnCodeInconnuOuRevoqueRepondEncoreCodeInvalide(): void
    {
        $client = static::createClient();
        $this->edj($client);

        $reponse = $this->call($client, 'POST', '/api/auth/register', ['email' => 'faux@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille', 'code' => 'ZZZZZZZZZZ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame("Code d'invitation invalide ou expiré.", $reponse['error']);
        self::assertSame([], $this->appelsEdj);
    }

    public function testF11S05EnModeCodeLAdhesionNEstPasDemandee(): void
    {
        $this->mode('code');
        $code = $this->creerCode();
        $client = static::createClient();
        $this->edj($client);

        $sans = $this->call($client, 'POST', '/api/auth/register', ['email' => 'nocode@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame("Code d'invitation invalide ou expiré.", $sans['error']);

        $this->call($client, 'POST', '/api/auth/register', ['email' => 'code@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille', 'code' => $code]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->appelsEdj);
    }

    public function testF11LeFormulaireConnaitLeMode(): void
    {
        $client = static::createClient();

        self::assertSame('adhesion', $this->call($client, 'GET', '/api/auth/registration')['mode']);
        $this->mode('inconnu');
        // Une valeur inconnue retombe sur le mode le plus fermé.
        self::assertSame('adhesion', $this->call($client, 'GET', '/api/auth/registration')['mode']);
    }

    // --- F11-S06 : droits

    public function testF11S06UnCompteBloqueGardeSesDroitsRgpd(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'rgpd@example.test');

        $this->call($client, 'GET', '/api/user/export', token: $token);
        self::assertResponseIsSuccessful();
        // Un mauvais mot de passe répond 403 « incorrect » : ce qui compte est que ce ne soit pas `adhesion_requise`.
        $mdp = $this->call($client, 'PATCH', '/api/user/password', ['currentPassword' => 'faux', 'newPassword' => 'nouveau-solide-1'], $token);
        self::assertNotSame('adhesion_requise', $mdp['code'] ?? null);
        $suppression = $this->call($client, 'DELETE', '/api/user/account', ['password' => 'faux'], $token);
        self::assertNotSame('adhesion_requise', $suppression['code'] ?? null);
    }

    public function testF11S06UnMembreSansNumeroEstBloqueHorsDesRoutesDeRattachement(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'ancien@example.test');

        $refus = $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('adhesion_requise', $refus['code']);
        $this->call($client, 'GET', '/api/user/preferences', token: $token);
        self::assertResponseStatusCodeSame(403);

        // Hors blocage : la session, /api/auth/* et le rattachement.
        $moi = $this->call($client, 'GET', '/api/auth/me', token: $token);
        self::assertResponseIsSuccessful();
        self::assertNull($moi['membershipNumber']);
        $this->call($client, 'POST', '/api/auth/refresh', token: $token);
        self::assertResponseIsSuccessful();
        // Un visiteur reste à 401, pas 403.
        $this->call($client, 'GET', '/api/library');
        self::assertResponseStatusCodeSame(401);
    }

    public function testF11S06LesVipEtLesAdminsNeSontJamaisBloques(): void
    {
        $client = static::createClient();
        $vip = $this->compteExistant($client, 'vip@example.test');
        $admin = $this->compteExistant($client, 'admin@example.test');
        $this->db()->executeStatement("UPDATE app_user SET role = 'vip' WHERE email = 'vip@example.test'");
        $this->db()->executeStatement("UPDATE app_user SET is_admin = TRUE WHERE email = 'admin@example.test'");

        $this->call($client, 'GET', '/api/library', token: $vip);
        self::assertResponseIsSuccessful();
        $this->call($client, 'GET', '/api/library', token: $admin);
        self::assertResponseIsSuccessful();
    }

    public function testF11S06UnCompteDispenseParSonCodeNEstPasBloque(): void
    {
        $client = static::createClient();
        $code = $this->creerCode(UserRole::Member, dispense: true);
        $this->edj($client);
        $this->call($client, 'POST', '/api/auth/register', ['email' => 'dispense2@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille', 'code' => $code]);
        $this->db()->executeStatement("UPDATE app_user SET email_verified_at = NOW() WHERE email = 'dispense2@example.test'");
        $token = $this->call($client, 'POST', '/api/auth/login', ['email' => 'dispense2@example.test', 'password' => 'mot-de-passe-solide'])['token'];

        $this->call($client, 'GET', '/api/library', token: $token);

        self::assertResponseIsSuccessful();
    }

    public function testF11S06EnModeLibreAucunBlocage(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'libre@example.test');
        $this->mode('libre');

        $this->call($client, 'GET', '/api/library', token: $token);

        self::assertResponseIsSuccessful();
    }

    public function testF11S06LeRattachementExigeUneSession(): void
    {
        $client = static::createClient();

        $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => self::EMAIL_ADHESION]);

        self::assertResponseStatusCodeSame(401);
    }

    // --- F11-S07 : rattachement d'un compte existant

    public function testF11S07LeRattachementDebloqueLeCompteEtLeNumeroEstUnique(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'rattache@example.test');
        $autre = $this->compteExistant($client, 'autre@example.test');
        $this->edj($client);

        $user = $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'edj 12', 'membershipEmail' => self::EMAIL_ADHESION], $token);

        self::assertResponseIsSuccessful();
        self::assertSame('EDJ-0012', $user['membershipNumber']);
        self::assertSame($this->fin(), $user['membershipValidUntil']);
        $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseIsSuccessful();

        // Le même numéro sur un autre compte : refus, ce compte reste bloqué.
        $refus = $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => self::EMAIL_ADHESION], $autre);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $refus['error']);
        $this->call($client, 'GET', '/api/library', token: $autre);
        self::assertResponseStatusCodeSame(403);

        // Son propre numéro ne compte pas comme « déjà pris » : un compte peut revérifier.
        $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => self::EMAIL_ADHESION], $token);
        self::assertResponseIsSuccessful();
    }

    public function testF11S07UnCoupleFauxLaisseLeCompteBloque(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'faux@example.test');
        $this->edj($client, fn () => $this->inactif());

        $reponse = $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => 'x@example.test'], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(self::MESSAGE_REFUS, $reponse['error']);
        $this->call($client, 'GET', '/api/library', token: $token);
        self::assertResponseStatusCodeSame(403);
    }

    public function testF11S07EdjCoupeLeRattachementRepondIndisponible(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'coupe@example.test');
        $this->edj($client, static fn () => new MockResponse('', ['http_code' => 503]));

        $reponse = $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => 'x@example.test'], $token);

        self::assertResponseStatusCodeSame(503);
        self::assertSame(self::MESSAGE_PANNE, $reponse['error']);
    }

    // --- F11-S08 : débit

    public function testF11S08SixEchecsSurUnMemeNumeroPuisCentVingtNeCoutentPlusRien(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'devineur@example.test');
        $this->edj($client, fn () => $this->inactif());

        for ($i = 1; $i <= 6; ++$i) {
            $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => "essai$i@example.test"], $token);
            self::assertResponseStatusCodeSame(422, "échec $i");
        }
        self::assertCount(6, $this->appelsEdj);

        $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => 'essai7@example.test'], $token);

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThanOrEqual(1, (int) $client->getResponse()->headers->get('Retry-After'));
        // Le septième essai n'a pas atteint edj, et un autre numéro passe encore.
        self::assertCount(6, $this->appelsEdj);
        $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0099', 'membershipEmail' => 'essai@example.test'], $token);
        self::assertResponseStatusCodeSame(422);
    }

    public function testF11S08UnePanneDEdjNeCompteJamaisCommeUnEchec(): void
    {
        $client = static::createClient();
        $token = $this->compteExistant($client, 'patient@example.test');
        $this->edj($client, static fn () => new MockResponse('', ['http_code' => 500]));

        for ($i = 0; $i < 8; ++$i) {
            $this->call($client, 'POST', '/api/account/membership', ['membershipNumber' => 'EDJ-0012', 'membershipEmail' => 'a@example.test'], $token);
            self::assertResponseStatusCodeSame(503);
        }
    }

    public function testF11S08LInscriptionSeLimiteAussiParEchecs(): void
    {
        $client = static::createClient();
        $this->edj($client, fn () => $this->inactif());

        // Le limiteur d'inscription existant (5 par heure et par adresse) répond 429 avant le sixième échec :
        // on vérifie que la rafale est bien arrêtée, quel que soit le limiteur qui la coupe.
        $statuts = [];
        for ($i = 0; $i < 7; ++$i) {
            $this->inscrire($client, "rafale$i@example.test");
            $statuts[] = $client->getResponse()->getStatusCode();
        }

        self::assertSame(429, end($statuts));
        self::assertLessThanOrEqual(6, \count($this->appelsEdj));
    }

    // --- F11-S09 : données

    public function testF11S09LEmailDAdhesionNEstNiEnBaseNiDansLesReponses(): void
    {
        $client = static::createClient();
        $this->edj($client);

        $reponse = $this->inscrire($client, 'discret@example.test');
        self::assertResponseStatusCodeSame(201);

        self::assertStringNotContainsString(self::EMAIL_ADHESION, (string) json_encode($reponse));
        // Aucune colonne d'aucune table ne porte l'e-mail d'adhésion.
        foreach (['app_user', 'invitation_code', 'user_token'] as $table) {
            $contenu = (string) $this->db()->fetchOne(\sprintf('SELECT COALESCE(string_agg(to_json(t)::text, \'\'), \'\') FROM %s t', $table));
            self::assertStringNotContainsString(self::EMAIL_ADHESION, $contenu, $table);
        }
        $moi = $this->db()->fetchAssociative("SELECT to_json(u)::text AS j FROM app_user u WHERE email = 'discret@example.test'");
        self::assertStringNotContainsString(self::EMAIL_ADHESION, $moi['j']);
        // Ni dans l'e-mail de confirmation.
        self::assertStringNotContainsString(self::EMAIL_ADHESION, $this->courrier()?->toString() ?? '');
    }

    public function testF11S09LeClientNeJournaliseNiNumeroNiEmailNiCorps(): void
    {
        $journal = new class extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $lignes = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lignes[] = $message.' '.json_encode($context);
            }
        };
        $cas = [
            new MockResponse('{"actif":true,"jusqu_au":"'.$this->fin().'"}'),
            new MockResponse('', ['http_code' => 500]),
            new MockResponse('{"actif":true,"jusqu_au":"EDJ-0012 '.self::EMAIL_ADHESION.'"}'),
            new MockResponse('illisible '.self::EMAIL_ADHESION),
        ];
        $exceptions = [];
        foreach ($cas as $reponse) {
            $client = new \App\Membership\AdhesionClient(new MockHttpClient([$reponse]), 'http://edj.test', 'secret-de-test-edj', $journal);
            try {
                $client->verify('EDJ-0012', self::EMAIL_ADHESION);
            } catch (\App\Membership\AdhesionUnavailableException $e) {
                $exceptions[] = $e->getMessage().$e->getTraceAsString().($e->getPrevious()?->getMessage() ?? '');
            }
        }
        $client = new \App\Membership\AdhesionClient(new MockHttpClient(static fn () => throw new TransportException('Connexion http://edj.test impossible '.self::EMAIL_ADHESION)), 'http://edj.test', 'secret-de-test-edj', $journal);
        try {
            $client->verify('EDJ-0012', self::EMAIL_ADHESION);
        } catch (\App\Membership\AdhesionUnavailableException $e) {
            self::assertNull($e->getPrevious());
        }

        $tout = implode("\n", $journal->lignes);
        self::assertNotSame('', $tout);
        foreach (['EDJ-0012', self::EMAIL_ADHESION, 'secret-de-test-edj'] as $interdit) {
            self::assertStringNotContainsString($interdit, $tout);
        }
        foreach ($exceptions as $message) {
            self::assertStringNotContainsString(self::EMAIL_ADHESION, $message);
        }
    }

    // --- Administration des codes

    public function testLAdministrationCocheLaDispenseSurUnCode(): void
    {
        $client = static::createClient();
        $this->mode('libre');
        $admin = $this->register($client, 'admin-codes@example.test');
        $this->db()->executeStatement("UPDATE app_user SET is_admin = TRUE WHERE email = 'admin-codes@example.test'");

        $defaut = $this->call($client, 'POST', '/api/admin/invitations', ['label' => 'Par défaut', 'maxUses' => 1], $admin);
        $dispense = $this->call($client, 'POST', '/api/admin/invitations', ['label' => 'Partenaire', 'maxUses' => 1, 'dispenseAdhesion' => true], $admin);

        self::assertFalse($defaut['dispenseAdhesion']);
        self::assertTrue($dispense['dispenseAdhesion']);
        $liste = $this->call($client, 'GET', '/api/admin/invitations', token: $admin);
        self::assertContains(true, array_column($liste, 'dispenseAdhesion'));
    }
}
