<?php

declare(strict_types=1);

namespace App\Membership;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Vérifie qu'un couple (numéro, e-mail d'adhésion) désigne un adhérent à jour, pour l'inscription et le
 * rattachement d'un compte existant : un seul chemin, un seul message négatif.
 *
 * Refus = null, sans distinguer format illisible, numéro déjà rattaché à un autre compte, couple faux ou adhésion
 * expirée. Les refus (jamais les pannes d'edj) consomment trois plafonds d'échecs ; tant qu'un seul est
 * épuisé, on ne contacte plus edj :
 *  - par adresse ET numéro : 6 échecs en 10 minutes (on ne devine pas l'e-mail d'un numéro par essais) ;
 *  - par adresse : 20 échecs en 10 minutes (balayage de numéros) ;
 *  - par numéro, toutes adresses : 30 échecs par heure (essais répartis).
 * L'e-mail d'adhésion n'est ni stocké, ni journalisé, ni utilisé comme clé de limiteur.
 *
 * Les plafonds se lisent avant l'appel à edj et se consomment après : sans verrou, des tentatives lancées en
 * parallèle liraient toutes un compteur encore intact et passeraient toutes. Un verrou consultatif PostgreSQL par
 * adresse et par numéro met ces tentatives en file, de sorte que chacune lise le compteur laissé par la précédente.
 */
final class MembershipVerifier
{
    public const REFUSED_MESSAGE = 'Numéro, e-mail ou adhésion non valides. Voir avec l\'association.';
    public const UNAVAILABLE_MESSAGE = 'Vérification momentanément impossible, réessayez plus tard.';

    public function __construct(
        private readonly AdhesionClient $client,
        private readonly Connection $connection,
        #[Target('adhesion_failure_pair.limiter')]
        private readonly RateLimiterFactoryInterface $pairLimiter,
        #[Target('adhesion_failure_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
        #[Target('adhesion_failure_number.limiter')]
        private readonly RateLimiterFactoryInterface $numberLimiter,
        /** Attente maximale d'un verrou, en millisecondes : au-delà, l'essai est refusé comme trop fréquent. */
        private readonly int $lockWaitMs = 8000,
    ) {
    }

    /**
     * @param int|null $ownerId compte qui rattache (son propre numéro n'est pas « déjà pris »)
     *
     * @throws AdhesionThrottledException   trop d'échecs
     * @throws AdhesionUnavailableException edj ne répond pas : rien n'est créé, aucun échec compté
     */
    public function verify(string $rawNumber, string $email, string $ip, ?int $ownerId = null): ?Membership
    {
        $number = self::normalizeNumber($rawNumber);
        $email = trim($email);
        // Une saisie vide n'est pas une tentative de deviner : on refuse sans appeler edj ni compter.
        if ('' === trim($rawNumber) || '' === $email) {
            return null;
        }

        $subject = $number ?? mb_strtoupper(trim($rawNumber));
        $limiters = $this->limiters($ip, $subject);

        return $this->locked(['ip-'.$ip, 'numero-'.sha1($subject)], function () use ($limiters, $number, $email, $ownerId): ?Membership {
            $this->assertNotThrottled($limiters);

            $membership = null;
            if (null !== $number && !$this->isTaken($number, $ownerId)) {
                $until = $this->client->verify($number, $email);
                $membership = null === $until ? null : new Membership($number, $until);
            }

            if (null === $membership) {
                foreach ($limiters as $limiter) {
                    $limiter->consume();
                }
            }

            return $membership;
        });
    }

    /**
     * Exécute `$action` en tenant un verrou consultatif par clé, toujours pris dans l'ordre où elles sont données
     * (pas d'interblocage) et relâché quoi qu'il arrive.
     *
     * @template T
     *
     * @param list<string>  $keys
     * @param callable(): T $action
     *
     * @return T
     *
     * @throws AdhesionThrottledException verrou non obtenu à temps
     */
    private function locked(array $keys, callable $action): mixed
    {
        $held = [];
        try {
            foreach ($keys as $key) {
                $deadline = microtime(true) + $this->lockWaitMs / 1000;
                while (!$this->connection->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', ['adhesion|'.$key])) {
                    if (microtime(true) >= $deadline) {
                        throw new AdhesionThrottledException(5);
                    }
                    usleep(50_000);
                }
                $held[] = $key;
            }

            return $action();
        } finally {
            foreach (array_reverse($held) as $key) {
                $this->connection->fetchOne('SELECT pg_advisory_unlock(hashtextextended(?, 0))', ['adhesion|'.$key]);
            }
        }
    }

    /** Compte un échec que la base a révélé après coup (index unique, concurrence). */
    public function recordFailure(string $number, string $ip): void
    {
        foreach ($this->limiters($ip, $number) as $limiter) {
            $limiter->consume();
        }
    }

    private function isTaken(string $number, ?int $ownerId): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM app_user WHERE membership_number = :n AND id IS DISTINCT FROM :id',
            ['n' => $number, 'id' => $ownerId],
        );
    }

    /** @return list<\Symfony\Component\RateLimiter\LimiterInterface> */
    private function limiters(string $ip, string $number): array
    {
        $hash = sha1($number);

        return [
            $this->pairLimiter->create($ip.'|'.$hash),
            $this->ipLimiter->create($ip),
            $this->numberLimiter->create($hash),
        ];
    }

    /** @param list<\Symfony\Component\RateLimiter\LimiterInterface> $limiters */
    private function assertNotThrottled(array $limiters): void
    {
        foreach ($limiters as $limiter) {
            // consume(0) lit l'état sans rien consommer : on ne compte que les échecs.
            $state = $limiter->consume(0);
            if ($state->getRemainingTokens() < 1) {
                throw new AdhesionThrottledException(max(1, $state->getRetryAfter()->getTimestamp() - time()));
            }
        }
    }

    /** « edj 123 », « EDJ-0123 » ou « 123 » donnent EDJ-0123 ; tout le reste est refusé. */
    public static function normalizeNumber(string $raw): ?string
    {
        $compact = strtoupper((string) preg_replace('/[\s\-]+/', '', $raw));

        return 1 === preg_match('/^(?:EDJ)?(\d{1,12})$/', $compact, $m)
            ? 'EDJ-'.str_pad($m[1], 4, '0', \STR_PAD_LEFT)
            : null;
    }
}
