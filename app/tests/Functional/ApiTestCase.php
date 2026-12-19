<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\RawMessage;

abstract class ApiTestCase extends WebTestCase
{
    /** Nombre de courriers déjà envoyés quand la dernière requête a démarré. */
    private int $courriersAvantRequete = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Les compteurs de limitation (tentatives de connexion, inscriptions) ne doivent pas déborder d'un test à l'autre.
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        // Idem pour le cache applicatif (profil de goûts par identifiant de membre) : la base repart de zéro à chaque
        // suite, donc des identifiants reviennent, et un profil gardé par une exécution précédente fausserait celle-ci.
        static::getContainer()->get('cache.app')->clear();
        static::ensureKernelShutdown();
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    protected function call(KernelBrowser $client, string $method, string $uri, ?array $body = null, ?string $token = null): array
    {
        // Depuis Symfony 8.2, les assertions de courrier voient aussi les requêtes précédentes du client :
        // on retient le point de départ pour ne lire que ce que la dernière requête a envoyé.
        $this->courriersAvantRequete = \count(self::getMailerMessages());

        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $client->request($method, $uri, server: $server, content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));

        return json_decode($client->getResponse()->getContent() ?: 'null', true) ?? [];
    }

    /**
     * Crée un compte et le rend utilisable : l'inscription ne donne plus de session avant la confirmation
     * de l'adresse, donc on confirme par SQL (le parcours par e-mail a ses propres tests) puis on se connecte.
     */
    protected function register(KernelBrowser $client, string $email, string $password = 'mot-de-passe-solide'): string
    {
        $this->call($client, 'POST', '/api/auth/register', ['email' => $email, 'password' => $password]);
        // L'inscription ne demande plus le nom : l'accueil de première connexion s'en charge, déjà fait ici.
        static::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE app_user SET email_verified_at = NOW(), display_name = ?, onboarded_at = NOW() WHERE email = ?',
            ['Membre '.substr(md5($email), 0, 6), $email],
        );

        return $this->call($client, 'POST', '/api/auth/login', ['email' => $email, 'password' => $password])['token'] ?? '';
    }

    /** Courriers envoyés par la dernière requête seulement. */
    protected function assertCourriers(int $attendus): void
    {
        self::assertCount($attendus, $this->courriersDeLaRequete());
    }

    protected function courrier(int $index = 0): ?RawMessage
    {
        return $this->courriersDeLaRequete()[$index] ?? null;
    }

    /** @return list<RawMessage> */
    private function courriersDeLaRequete(): array
    {
        return \array_slice(self::getMailerMessages(), $this->courriersAvantRequete);
    }
}
