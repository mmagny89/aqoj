<?php

declare(strict_types=1);

namespace App\Security;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Anti-robot des formulaires d'accès : preuve de travail ALTCHA, auto-hébergée (aucun service tiers, aucune
 * donnée du visiteur ne sort du serveur).
 *
 * Le serveur signe un défi (`GET /api/auth/captcha`), le navigateur le résout en tâche de fond, puis renvoie la
 * preuve dans `altchaPayload`. Un défi n'est accepté qu'une fois (sa signature est mémorisée jusqu'à son expiration).
 *
 * Secret vide = vérification désactivée hors production ; en production, secret vide = tout est refusé
 * (un oubli ne doit rien ouvrir en silence). Tout doute (preuve absente, illisible, expirée, rejouée) vaut refus.
 */
class Captcha
{
    /** Itérations PBKDF2 par essai : le navigateur en fait quelques milliers, un robot qui force doit payer autant. */
    private const COST = 20000;

    /** Durée de vie d'un défi, en secondes. */
    private const TTL = 300;

    private readonly Altcha $altcha;
    private readonly Pbkdf2 $algorithm;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'ALTCHA_HMAC_SECRET')]
        private readonly string $secret,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        /** Les tests le baissent : résoudre un défi en PHP coûte des secondes au coût réel. */
        private readonly int $cost = self::COST,
    ) {
        $this->altcha = new Altcha(hmacSignatureSecret: $this->secret);
        $this->algorithm = new Pbkdf2();
    }

    public function isEnabled(): bool
    {
        return '' !== $this->secret;
    }

    /**
     * Nouveau défi signé, au format attendu par le widget.
     *
     * @return array<string, mixed>
     */
    public function challenge(): array
    {
        return $this->altcha->createChallenge(new CreateChallengeOptions(
            algorithm: $this->algorithm,
            cost: $this->cost,
            expiresAt: time() + self::TTL,
        ))->toArray();
    }

    public function verify(mixed $payload): bool
    {
        if (!$this->isEnabled()) {
            if ('prod' === $this->environment) {
                $this->logger->error('Captcha : ALTCHA_HMAC_SECRET absent en production, envoi refusé.');

                return false;
            }

            return true;
        }

        if (!\is_string($payload) || '' === $payload || \strlen($payload) > 8192) {
            return false;
        }

        try {
            $parsed = Payload::fromBase64($payload);
            $result = $this->altcha->verifySolution(new VerifySolutionOptions(algorithm: $this->algorithm, payload: $parsed));
        } catch (\Throwable) {
            return false;
        }
        if (!$result->verified) {
            return false;
        }

        return $this->consume((string) $parsed->challenge->signature, $parsed->challenge->parameters->expiresAt);
    }

    /** Un défi ne sert qu'une fois : sa signature (unique par défi) est gardée jusqu'à l'expiration du défi. */
    private function consume(string $signature, int|float|null $expiresAt): bool
    {
        $item = $this->cache->getItem('altcha_'.hash('sha256', $signature));
        if ($item->isHit()) {
            return false;
        }
        $item->set(true)->expiresAfter(max(60, (int) ceil(($expiresAt ?? time() + self::TTL) - time()) + 5));
        $this->cache->save($item);

        return true;
    }
}
