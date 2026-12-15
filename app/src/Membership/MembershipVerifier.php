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

        $limiters = $this->limiters($ip, $number ?? mb_strtoupper(trim($rawNumber)));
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
