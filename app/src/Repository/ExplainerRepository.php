<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Membership\RegistrationMode;
use App\Membership\RegistrationPolicy;
use Doctrine\DBAL\Connection;

/**
 * F18 : volontaires pour expliquer un jeu (table `explainer`, hors mapping Doctrine comme `user_game`).
 * Aucune méthode ne liste les jeux d'un membre : pas d'énumération par membre.
 */
class ExplainerRepository
{
    /** Noms affichés au plus ; les suivants se résument en « et N autres ». */
    public const DISPLAY_LIMIT = 20;

    public function __construct(
        private readonly Connection $conn,
        private readonly RegistrationPolicy $policy,
    ) {
    }

    /**
     * Pose le volontariat (idempotent, sûr en concurrence). Le nom affiché est celui du compte, jamais copié ici.
     *
     * @return bool vrai si la ligne vient d'être créée
     */
    public function volunteer(User $user, int $gameId): bool
    {
        return (bool) $this->conn->fetchOne(
            'WITH ins AS (INSERT INTO explainer (user_id, game_id) VALUES (?, ?) ON CONFLICT (user_id, game_id) DO NOTHING RETURNING 1)
             SELECT COUNT(*) FROM ins',
            [$user->getId(), $gameId],
        );
    }

    public function withdraw(User $user, int $gameId): void
    {
        $this->conn->executeStatement('DELETE FROM explainer WHERE user_id = ? AND game_id = ?', [$user->getId(), $gameId]);
    }

    /** Vrai si le membre s'est proposé pour ce jeu. */
    public function isVolunteer(User $user, int $gameId): bool
    {
        return false !== $this->conn->fetchOne('SELECT 1 FROM explainer WHERE user_id = ? AND game_id = ?', [$user->getId(), $gameId]);
    }

    /**
     * Volontaires actifs d'un jeu, sans l'appelant : `names` (20 au plus, ordre alphabétique) et `others` (le reste).
     * Ni e-mail ni identifiant ne sortent.
     *
     * @return array{names: list<string>, others: int}
     */
    public function forGame(int $gameId, User $viewer): array
    {
        $from = 'FROM explainer e JOIN app_user u ON u.id = e.user_id
                 WHERE e.game_id = ? AND e.user_id <> ? AND u.display_name IS NOT NULL AND '.$this->activeCondition();
        $params = [$gameId, $viewer->getId()];

        $names = $this->conn->fetchFirstColumn(
            'SELECT u.display_name '.$from.' ORDER BY LOWER(u.display_name), u.display_name LIMIT '.self::DISPLAY_LIMIT,
            $params,
        );
        $total = (int) $this->conn->fetchOne('SELECT COUNT(*) '.$from, $params);

        return ['names' => array_map('strval', $names), 'others' => max(0, $total - \count($names))];
    }

    /**
     * « Actif » : hors mode `adhesion`, tous les comptes ; en mode `adhesion`, ceux que `User::requiresMembership()` ne ferme pas
     * (même règle, écrite en SQL pour ne pas charger les comptes).
     */
    public function activeCondition(): string
    {
        if (RegistrationMode::Adhesion !== $this->policy->mode()) {
            return 'TRUE';
        }

        return "NOT (u.role = 'member' AND NOT u.is_admin AND NOT u.membership_exempt AND (u.membership_number IS NULL OR u.membership_expired))";
    }
}
