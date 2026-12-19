<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class OnboardingTest extends ApiTestCase
{
    private const PASSWORD = 'mot-de-passe-solide';

    private function compteNeuf(string $email): string
    {
        $client = static::createClient();
        $this->call($client, 'POST', '/api/auth/register', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        static::getContainer()->get(Connection::class)->executeStatement('UPDATE app_user SET email_verified_at = NOW() WHERE email = ?', [$email]);

        $session = $this->call($client, 'POST', '/api/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertFalse($session['user']['onboarded']);
        self::assertNull($session['user']['displayName']);

        return $session['token'];
    }

    public function testLInscriptionNeDemandeNiNomNiRienD(): void
    {
        $this->compteNeuf('accueil@example.test');
    }

    public function testLAccueilExigeUnNomAvantDeSeTerminer(): void
    {
        $token = $this->compteNeuf('sans-nom@example.test');
        $client = static::getClient();
        self::assertInstanceOf(KernelBrowser::class, $client);

        $this->call($client, 'POST', '/api/user/onboarding', [], $token);
        self::assertResponseStatusCodeSame(422);

        $this->call($client, 'PUT', '/api/user/display-name', ['displayName' => 'Camille'], $token);
        self::assertResponseIsSuccessful();
        $fin = $this->call($client, 'POST', '/api/user/onboarding', [], $token);
        self::assertResponseIsSuccessful();
        self::assertTrue($fin['user']['onboarded']);

        $moi = $this->call($client, 'GET', '/api/auth/me', token: $token);
        self::assertTrue($moi['onboarded']);
    }

    public function testLAccueilEstRefuseSansSession(): void
    {
        $client = static::createClient();
        $this->call($client, 'POST', '/api/user/onboarding', []);
        self::assertResponseStatusCodeSame(401);
    }
}
