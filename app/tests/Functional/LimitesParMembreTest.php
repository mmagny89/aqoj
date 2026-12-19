<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Plafonds par membre des routes coûteuses (import BGG, analyses MyLudo, retours) et plafond de connexion par compte. */
final class LimitesParMembreTest extends ApiTestCase
{
    public function testLImportBggEstPlafonneParMembre(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'import-plafond@example.test');

        // Sans pseudo BGG la route répond 400 sans appeler BGG : seul le compteur avance.
        for ($i = 0; $i < 6; ++$i) {
            $this->call($client, 'POST', '/api/bgg/import', ['username' => ''], $token);
            self::assertResponseStatusCodeSame(400);
        }
        $reponse = $this->call($client, 'POST', '/api/bgg/import', ['username' => ''], $token);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertStringContainsString('imports BGG', $reponse['error']);

        // Un autre membre a son propre compteur.
        $autre = $this->register($client, 'import-plafond-autre@example.test');
        $this->call($client, 'POST', '/api/bgg/import', ['username' => ''], $autre);
        self::assertResponseStatusCodeSame(400);
    }

    public function testLesAnalysesMyLudoPartagentUnPlafondParMembre(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'analyse-plafond@example.test');

        for ($i = 0; $i < 30; ++$i) {
            $this->call($client, 'POST', 0 === $i % 2 ? '/api/myludo/analyze' : '/api/myludo/plays/analyze', [], $token);
            self::assertResponseStatusCodeSame(400);
        }
        $this->call($client, 'POST', '/api/myludo/analyze', [], $token);
        self::assertResponseStatusCodeSame(429);
        $this->call($client, 'POST', '/api/myludo/plays/analyze', [], $token);
        self::assertResponseStatusCodeSame(429);
    }

    public function testLesRetoursSurUnePropositionSontPlafonnes(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'retours-plafond@example.test');

        for ($i = 0; $i < 240; ++$i) {
            $this->call($client, 'PUT', '/api/games/1/feedback', ['verdict' => 'inconnu'], $token);
            self::assertResponseStatusCodeSame(400);
        }
        $this->call($client, 'PUT', '/api/games/1/feedback', ['verdict' => 'inconnu'], $token);
        self::assertResponseStatusCodeSame(429);
        // Le retrait compte dans le même plafond.
        $this->call($client, 'DELETE', '/api/games/1/feedback', null, $token);
        self::assertResponseStatusCodeSame(429);
    }

    public function testLaConnexionEstPlafonneeParCompteMemeDepuisDesAdressesDifferentes(): void
    {
        $client = static::createClient();
        // Les compteurs survivent d'une exécution à l'autre (cache de l'application) : compte et adresses propres à chacune.
        $cible = 'cible-'.bin2hex(random_bytes(4)).'@example.test';
        $bloc = random_int(1, 250).'.'.random_int(1, 250);
        $this->register($client, $cible);

        // L'ouverture de session de register() a déjà compté pour un essai : 49 échecs épuisent les 50.
        for ($i = 0; $i < 49; ++$i) {
            $this->tenter($client, $cible, 'mauvais-'.$i, $bloc.'.1.'.($i + 1));
            self::assertResponseStatusCodeSame(401);
        }
        // Une adresse encore jamais vue, avec le bon mot de passe : le compte est déjà plafonné.
        $this->tenter($client, $cible, 'mot-de-passe-solide', $bloc.'.2.1');
        self::assertResponseStatusCodeSame(429);

        // Un autre compte, depuis la même adresse neuve, n'est pas touché.
        $this->tenter($client, 'inconnu-'.bin2hex(random_bytes(4)).'@example.test', 'x', $bloc.'.2.1');
        self::assertResponseStatusCodeSame(401);
    }

    private function tenter(KernelBrowser $client, string $email, string $motDePasse, string $adresse): void
    {
        $client->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $adresse], content: json_encode(['email' => $email, 'password' => $motDePasse], \JSON_THROW_ON_ERROR));
    }
}
