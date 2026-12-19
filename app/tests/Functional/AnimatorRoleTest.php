<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** F13 : rôle animateur. */
final class AnimatorRoleTest extends ApiTestCase
{
    private function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    private function commande(string $email, bool $revoke = false): CommandTester
    {
        $testeur = new CommandTester((new Application(self::$kernel))->find('app:user:animator'));
        $testeur->execute(['email' => $email] + ($revoke ? ['--revoke' => true] : []));

        return $testeur;
    }

    private function drapeau(string $email): bool
    {
        return (bool) $this->conn()->fetchOne('SELECT is_animator FROM app_user WHERE email = ?', [$email]);
    }

    // F13-S01
    public function testLaCommandePoseLeDrapeauEtLeRole(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'anim@example.test');
        self::assertFalse($this->drapeau('anim@example.test'));

        $testeur = $this->commande('anim@example.test');

        self::assertSame(0, $testeur->getStatusCode());
        self::assertTrue($this->drapeau('anim@example.test'));
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'anim@example.test']);
        $em->refresh($user);
        self::assertContains('ROLE_ANIMATOR', $user->getRoles());
        self::assertNotEmpty($token);
    }

    // F13-S02
    public function testRevokeRetireLeRole(): void
    {
        $client = static::createClient();
        $this->register($client, 'anim2@example.test');
        $this->commande('anim2@example.test');

        $testeur = $this->commande('anim2@example.test', true);

        self::assertSame(0, $testeur->getStatusCode());
        self::assertFalse($this->drapeau('anim2@example.test'));
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'anim2@example.test']);
        $em->refresh($user);
        self::assertNotContains('ROLE_ANIMATOR', $user->getRoles());
    }

    // F13-S03
    public function testEmailInconnuEchoueSansRienModifier(): void
    {
        $client = static::createClient();
        $this->register($client, 'autre@example.test');
        $avant = $this->conn()->fetchOne('SELECT COUNT(*) FROM app_user WHERE is_animator');

        $testeur = $this->commande('inconnu@example.test');

        self::assertNotSame(0, $testeur->getStatusCode());
        self::assertSame($avant, $this->conn()->fetchOne('SELECT COUNT(*) FROM app_user WHERE is_animator'));
    }

    // F13-S04
    public function testUnAnimateurNOuvrePasLAdministration(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'anim3@example.test');
        $this->commande('anim3@example.test');

        $this->call($client, 'GET', '/api/admin/games', token: $token);

        self::assertResponseStatusCodeSame(403);
    }

    // F13-S05
    public function testUnAdminPasseLaGardeAnimateur(): void
    {
        $client = static::createClient();
        $this->register($client, 'admin-anim@example.test');
        $this->conn()->executeStatement('UPDATE app_user SET is_admin = TRUE WHERE email = ?', ['admin-anim@example.test']);
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'admin-anim@example.test']);
        $em->refresh($user);
        self::assertNotContains('ROLE_ANIMATOR', $user->getRoles(), 'Le rôle n\'est pas posé en base pour un admin.');

        // La garde `ROLE_ANIMATOR` lit les rôles atteignables par la hiérarchie de sécurité.
        $atteignables = static::getContainer()->get('security.role_hierarchy')->getReachableRoleNames($user->getRoles());

        self::assertContains('ROLE_ANIMATOR', $atteignables);
    }

    // F13-S06
    public function testIsAnimatorSeulementPourLeCompteLuiMeme(): void
    {
        $client = static::createClient();
        $tokenA = $this->register($client, 'a@example.test');
        $this->register($client, 'b@example.test');
        $this->commande('a@example.test');

        $moi = $this->call($client, 'GET', '/api/auth/me', token: $tokenA);
        self::assertTrue($moi['isAnimator']);

        // Un autre membre : jamais dans `/api/auth/me` ; seule la liste des comptes (admin) le montre, pour la modération.
        $this->conn()->executeStatement('UPDATE app_user SET is_admin = TRUE WHERE email = ?', ['a@example.test']);
        $liste = $this->call($client, 'GET', '/api/admin/users', token: $tokenA);
        $parEmail = array_column($liste['items'], null, 'email');
        self::assertFalse($parEmail['b@example.test']['isAnimator']);
        self::assertTrue($parEmail['a@example.test']['isAnimator']);
    }

    // F13-S07
    public function testLaColonneADefautFauxSurLesComptesExistants(): void
    {
        static::bootKernel();
        $colonne = $this->conn()->fetchAssociative(
            "SELECT is_nullable, column_default FROM information_schema.columns WHERE table_name = 'app_user' AND column_name = 'is_animator'",
        );

        self::assertNotFalse($colonne);
        self::assertSame('NO', $colonne['is_nullable']);
        self::assertStringContainsStringIgnoringCase('false', $colonne['column_default']);
    }
}
