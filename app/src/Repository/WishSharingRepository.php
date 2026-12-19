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

    /** Jeux « À emmener » au plus. */
    public const TO_BRING_LIMIT = 60;

    /**
     * F33 : jeux de la ludothèque de l'appelant que d'autres membres, qui partagent leurs envies et dont le compte est actif,
     * aimeraient jouer. `$activeCondition` est `ExplainerRepository::activeCondition()` (alias `u` = le souhaiteur).
     * Tri : nombre de souhaiteurs décroissant, puis titre. Ni e-mail ni identifiant de membre ne sortent.
     *
     * @return list<array{gameId: int, names: list<string>, others: int}> `names` : 20 au plus, ordre alphabétique
     */
    public function toBring(User $viewer, string $activeCondition): array
    {
        $from = "FROM user_game ug
                 JOIN game_feedback gf ON gf.game_id = ug.game_id AND gf.verdict = 'want_to_play' AND gf.user_id <> ug.user_id
                 JOIN wish_sharing ws ON ws.user_id = gf.user_id
                 JOIN app_user u ON u.id = gf.user_id
                 WHERE ug.user_id = ? AND ".$activeCondition;

        $ids = array_map('intval', $this->conn->fetchFirstColumn(
            'SELECT ug.game_id '.$from.' GROUP BY ug.game_id
             ORDER BY COUNT(*) DESC, LOWER((SELECT g.name FROM game g WHERE g.id = ug.game_id)), ug.game_id
             LIMIT '.self::TO_BRING_LIMIT,
            [$viewer->getId()],
        ));
        if ([] === $ids) {
            return [];
        }

        $byGame = array_fill_keys($ids, []);
        $rows = $this->conn->fetchAllAssociative(
            'SELECT ug.game_id, ws.display_name '.$from.' AND ug.game_id IN (?) ORDER BY LOWER(ws.display_name), ws.display_name',
            [$viewer->getId(), $ids],
            [\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
        foreach ($rows as $row) {
            $byGame[(int) $row['game_id']][] = (string) $row['display_name'];
        }

        $out = [];
        foreach ($ids as $id) {
            $all = $byGame[$id];
            $out[] = ['gameId' => $id, 'names' => \array_slice($all, 0, ExplainerRepository::DISPLAY_LIMIT), 'others' => max(0, \count($all) - ExplainerRepository::DISPLAY_LIMIT)];
        }

        return $out;
    }
}
