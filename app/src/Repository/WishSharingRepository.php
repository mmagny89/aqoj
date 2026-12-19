<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\DBAL\Connection;

/**
 * F32 : partage des envies de jeu (table `wish_sharing`, hors mapping Doctrine). Une ligne vaut consentement.
 * Aucune méthode ne liste les membres qui partagent : la lecture croisée (F33) passe par les jeux de l'appelant.
 */
class WishSharingRepository
{
    public function __construct(private readonly Connection $conn)
    {
    }

    /** Active ou met à jour (idempotent, sûr en concurrence). */
    public function enable(User $user, string $displayName): void
    {
        $this->conn->executeStatement(
            'INSERT INTO wish_sharing (user_id, display_name) VALUES (?, ?)
             ON CONFLICT (user_id) DO UPDATE SET display_name = EXCLUDED.display_name',
            [$user->getId(), $displayName],
        );
    }

    public function disable(User $user): void
    {
        $this->conn->executeStatement('DELETE FROM wish_sharing WHERE user_id = ?', [$user->getId()]);
    }

    /** Nom du partage actif, ou null s'il est désactivé. */
    public function activeName(User $user): ?string
    {
        $name = $this->conn->fetchOne('SELECT display_name FROM wish_sharing WHERE user_id = ?', [$user->getId()]);

        return false === $name ? null : (string) $name;
    }
}
