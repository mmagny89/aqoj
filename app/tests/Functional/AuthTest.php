<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class AuthTest extends ApiTestCase
{
    public function testLInscriptionRenduUnTokenQuiOuvreLaSession(): void
    {
        $client = static::createClient();

        $token = $this->register($client, 'joueur@example.test');
        $me = $this->call($client, 'GET', '/api/auth/me', token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame('joueur@example.test', $me['email']);
    }

    public function testUnEmailDejaPrisEstRefuse(): void
    {
        $client = static::createClient();
        $this->register($client, 'doublon@example.test');

        $this->call($client, 'POST', '/api/auth/register', ['email' => 'doublon@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille']);

        self::assertResponseStatusCodeSame(409);
    }

    public function testUnMotDePasseTropCourtEstRefuse(): void
    {
        $client = static::createClient();

        $this->call($client, 'POST', '/api/auth/register', ['email' => 'court@example.test', 'password' => 'court', 'displayName' => 'Camille']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testLaConnexionExigeLeBonMotDePasse(): void
    {
        $client = static::createClient();
        $this->register($client, 'login@example.test');

        $this->call($client, 'POST', '/api/auth/login', ['email' => 'login@example.test', 'password' => 'mauvais-mot-de-passe']);
        self::assertResponseStatusCodeSame(401);

        $this->call($client, 'POST', '/api/auth/login', ['email' => 'login@example.test', 'password' => 'mot-de-passe-solide']);
        self::assertResponseIsSuccessful();
    }

    public function testSansTokenLaSessionEstRefusee(): void
    {
        $client = static::createClient();

        $this->call($client, 'GET', '/api/auth/me');

        self::assertResponseStatusCodeSame(401);
    }

    public function testLesEssaisDeConnexionRepetesSontLimites(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; ++$i) {
            $this->call($client, 'POST', '/api/auth/login', ['email' => 'cible@example.test', 'password' => 'faux-'.$i]);
            self::assertResponseStatusCodeSame(401);
        }

        $this->call($client, 'POST', '/api/auth/login', ['email' => 'cible@example.test', 'password' => 'faux-encore']);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testLesInscriptionsRepeteesDUneMemeAdresseSontLimitees(): void
    {
        $client = static::createClient();

        for ($i = 0; $i < 5; ++$i) {
            $this->register($client, "inscrit{$i}@example.test");
        }

        $this->call($client, 'POST', '/api/auth/register', ['email' => 'trop@example.test', 'password' => 'mot-de-passe-solide', 'displayName' => 'Camille']);

        self::assertResponseStatusCodeSame(429);
    }

    public function testUnTokenPerimeNeCasseLesRoutesPubliques(): void
    {
        $client = static::createClient();

        $this->call($client, 'GET', '/api/health', token: 'jeton.illisible.xyz');

        self::assertResponseIsSuccessful();
    }
}
