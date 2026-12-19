<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use App\Security\Captcha;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CaptchaTest extends TestCase
{
    public function testAccepteUneSolutionValideUneSeuleFois(): void
    {
        $captcha = $this->captcha();
        $payload = $this->solve($captcha);

        self::assertTrue($captcha->verify($payload));
        self::assertFalse($captcha->verify($payload), 'un défi ne sert qu’une fois');
    }

    public function testRefuseUnePreuveAbsenteOuIllisible(): void
    {
        $captcha = $this->captcha();

        self::assertFalse($captcha->verify(null));
        self::assertFalse($captcha->verify(''));
        self::assertFalse($captcha->verify(['x']));
        self::assertFalse($captcha->verify('pas-du-base64'));
        self::assertFalse($captcha->verify(base64_encode('{"a":1}')));
    }

    public function testRefuseUneSignatureFabriqueeAvecUnAutreSecret(): void
    {
        $payload = $this->solve($this->captcha('un-autre-secret'));

        self::assertFalse($this->captcha()->verify($payload));
    }

    public function testRefuseUneSolutionAltereee(): void
    {
        $captcha = $this->captcha();
        $data = json_decode((string) base64_decode($this->solve($captcha), true), true);
        $data['solution']['counter'] = ($data['solution']['counter'] ?? 0) + 1;

        self::assertFalse($captcha->verify(base64_encode((string) json_encode($data))));
    }

    public function testDesactiveSansSecretHorsProduction(): void
    {
        $captcha = $this->captcha('', 'dev');

        self::assertFalse($captcha->isEnabled());
        self::assertTrue($captcha->verify(null));
    }

    public function testRefuseToutSansSecretEnProduction(): void
    {
        self::assertFalse($this->captcha('', 'prod')->verify('quoi-que-ce-soit'));
    }

    private function captcha(string $secret = 'secret-de-test', string $env = 'test'): Captcha
    {
        return new Captcha(new ArrayAdapter(), new NullLogger(), $secret, $env, 300);
    }

    /** Joue le rôle du navigateur : résout le défi et rend la preuve en base64. */
    private function solve(Captcha $captcha): string
    {
        $challenge = Challenge::fromArray($captcha->challenge());
        $solution = (new Altcha('inutile'))->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge));
        self::assertNotNull($solution);

        return (new Payload($challenge, $solution))->toBase64();
    }
}
