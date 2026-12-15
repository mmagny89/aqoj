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
     * Pose ou met à jour le volontariat (idempotent, sûr en concurrence).
     *
     * @return bool vrai si la ligne vient d'être créée
     */
    public function volunteer(User $user, int $gameId, string $displayName): bool
    {
        return (bool) $this->conn->fetchOne(
            'INSERT INTO explainer (user_id, game_id, display_name) VALUES (?, ?, ?)
             ON CONFLICT (user_id, game_id) DO UPDATE SET display_name = EXCLUDED.display_name
             RETURNING (xmax = 0)',
            [$user->getId(), $gameId, $displayName],
        );
    }

    public function withdraw(User $user, int $gameId): void
    {
        $this->conn->executeStatement('DELETE FROM explainer WHERE user_id = ? AND game_id = ?', [$user->getId(), $gameId]);
    }

    /** Le nom affiché du membre pour ce jeu, ou null s'il n'est pas volontaire. */
    public function displayNameFor(User $user, int $gameId): ?string
    {
        $name = $this->conn->fetchOne('SELECT display_name FROM explainer WHERE user_id = ? AND game_id = ?', [$user->getId(), $gameId]);

        return false === $name ? null : (string) $name;
    }

    /** Le dernier nom saisi par le membre, pour pré-remplir la case d'un autre jeu. */
    public function lastDisplayName(User $user): ?string
    {
        $name = $this->conn->fetchOne(
            'SELECT display_name FROM explainer WHERE user_id = ? ORDER BY created_at DESC, game_id DESC LIMIT 1',
            [$user->getId()],
        );

        return false === $name ? null : (string) $name;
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
                 WHERE e.game_id = ? AND e.user_id <> ? AND '.$this->activeCondition();
        $params = [$gameId, $viewer->getId()];

        $names = $this->conn->fetchFirstColumn(
            'SELECT e.display_name '.$from.' ORDER BY LOWER(e.display_name), e.display_name LIMIT '.self::DISPLAY_LIMIT,
            $params,
        );
        $total = (int) $this->conn->fetchOne('SELECT COUNT(*) '.$from, $params);

        return ['names' => array_map('strval', $names), 'others' => max(0, $total - \count($names))];
    }

    /**
     * « Actif » : hors mode `adhesion`, tous les comptes ; en mode `adhesion`, ceux que `User::requiresMembership()` ne ferme pas
     * (même règle, écrite en SQL pour ne pas charger les comptes).
     */
    private function activeCondition(): string
    {
        if (RegistrationMode::Adhesion !== $this->policy->mode()) {
            return 'TRUE';
        }

        return "NOT (u.role = 'member' AND NOT u.is_admin AND NOT u.membership_exempt AND (u.membership_number IS NULL OR u.membership_expired))";
    }
}
