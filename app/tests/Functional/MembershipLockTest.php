<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Membership\AdhesionClient;
use App\Membership\AdhesionThrottledException;
use App\Membership\MembershipVerifier;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Les plafonds d'échecs se lisent avant l'appel à edj et se consomment après : des essais parallèles les liraient tous
 * intacts. Un verrou par adresse et par numéro les met en file.
 */
final class MembershipLockTest extends KernelTestCase
{
    public function testUnEssaiParallelePourLeMemeNumeroAttendPuisEstRefuse(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();
        $client = $this->createMock(AdhesionClient::class);
        // Verrouillé : edj ne doit jamais être appelé.
        $client->expects(self::never())->method('verify');
        $verifieur = new MembershipVerifier(
            $client,
            $conteneur->get(Connection::class),
            $this->limiteur('adhesion_failure_pair'),
            $this->limiteur('adhesion_failure_ip'),
            $this->limiteur('adhesion_failure_number'),
            200,
        );

        $numero = 'EDJ-'.str_pad((string) random_int(1, 9999), 4, '0', \STR_PAD_LEFT);
        $autre = DriverManager::getConnection($conteneur->get(Connection::class)->getParams());
        $autre->fetchOne('SELECT pg_advisory_lock(hashtextextended(?, 0))', ['adhesion|numero-'.sha1($numero)]);

        try {
            $this->expectException(AdhesionThrottledException::class);
            $verifieur->verify($numero, 'adherent@example.test', '203.0.113.'.random_int(1, 250));
        } finally {
            $autre->close();
        }
    }

    public function testLeVerrouEstRelacheApresChaqueEssai(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();
        $client = $this->createStub(AdhesionClient::class);
        $client->method('verify')->willReturn(null);
        $connexion = $conteneur->get(Connection::class);
        $verifieur = new MembershipVerifier(
            $client,
            $connexion,
            $this->limiteur('adhesion_failure_pair'),
            $this->limiteur('adhesion_failure_ip'),
            $this->limiteur('adhesion_failure_number'),
            200,
        );
        $numero = 'EDJ-'.str_pad((string) random_int(1, 9999), 4, '0', \STR_PAD_LEFT);
        $ip = '198.51.100.'.random_int(1, 250);

        self::assertNull($verifieur->verify($numero, 'adherent@example.test', $ip));

        // Une autre session obtient aussitôt les deux verrous : aucun n'est resté pris.
        $autre = DriverManager::getConnection($connexion->getParams());
        try {
            self::assertTrue((bool) $autre->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', ['adhesion|ip-'.$ip]));
            self::assertTrue((bool) $autre->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', ['adhesion|numero-'.sha1($numero)]));
        } finally {
            $autre->close();
        }
    }

    private function limiteur(string $nom): RateLimiterFactoryInterface
    {
        return static::getContainer()->get('limiter.'.$nom);
    }
}
