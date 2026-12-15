<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\DBAL\Connection;

/**
 * Accès DBAL à la table user_game pour les données propres à la relation
 * utilisateur ↔ jeu (note BGG personnelle, etc.).
 */
class UserGameRepository
{
    public const ORIGIN_BGG = 'bgg';
    public const ORIGIN_MYLUDO = 'myludo';
    public const ORIGIN_MANUAL = 'manual';

    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * Retourne la map [gameId => bggUserRating|null] pour tous les jeux
     * de la collection d'un utilisateur.
     *
     * @return array<int, float|null>
     */
    public function getBggUserRatings(User $user): array
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT game_id, bgg_user_rating FROM user_game WHERE user_id = ?',
            [$user->getId()]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['game_id']] = null !== $row['bgg_user_rating']
                ? (float) $row['bgg_user_rating']
                : null;
        }

        return $map;
    }

    /**
     * Origine de chaque jeu de la ludothèque : `bgg`, `myludo` ou `manual`.
     *
     * @return array<int, string> gameId => origine
     */
    public function getOrigins(User $user): array
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT game_id, origin FROM user_game WHERE user_id = ?',
            [$user->getId()]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['game_id']] = (string) $row['origin'];
        }

        return $map;
    }

    /**
     * Retourne le set des gameId (int) possédés par l'utilisateur.
     *
     * @return array<int, int> clés = gameId (à tester avec isset)
     */
    public function getOwnedGameIds(User $user): array
    {
        $rows = $this->conn->fetchFirstColumn(
            'SELECT game_id FROM user_game WHERE user_id = ?',
            [$user->getId()]
        );

        return array_flip(array_map('intval', $rows));
    }

    /**
     * Sauvegarde en masse les notes BGG utilisateur lors de l'import.
     *
     * @param array<string, float|null> $ratingsByBggId bggId => rating
     */
    public function saveRatingsForUser(User $user, array $ratingsByBggId): void
    {
        if (empty($ratingsByBggId)) {
            return;
        }

        // Récupère les game_id correspondant aux bggIds
        $bggIds = array_keys($ratingsByBggId);
        $placeholders = implode(', ', array_fill(0, \count($bggIds), '?'));

        $rows = $this->conn->fetchAllAssociative(
            "SELECT id, bgg_id FROM game WHERE bgg_id IN ({$placeholders})",
            $bggIds
        );

        foreach ($rows as $row) {
            $rating = $ratingsByBggId[$row['bgg_id']] ?? null;
            $this->conn->executeStatement(
                'UPDATE user_game SET bgg_user_rating = ? WHERE user_id = ? AND game_id = ?',
                [$rating, $user->getId(), $row['id']]
            );
        }
    }

    /**
     * Ajoute des jeux à la ludothèque d'un joueur (ceux qui y sont déjà restent) et pose la note personnelle
     * quand elle est fournie, sans jamais effacer une note existante.
     *
     * @param array<int, float|null> $ratingsByGameId gameId => note (null = pas de note)
     *
     * Un jeu déjà présent garde son origine : un import ne requalifie jamais une ligne
     *
     * @return array{added: int, existing: int}
     */
    public function addMany(User $user, array $ratingsByGameId, string $origin = self::ORIGIN_MYLUDO): array
    {
        if ([] === $ratingsByGameId) {
            return ['added' => 0, 'existing' => 0];
        }

        $existing = \count(array_intersect_key($ratingsByGameId, $this->getOwnedGameIds($user)));

        foreach ($ratingsByGameId as $gameId => $rating) {
            $this->conn->executeStatement(
                'INSERT INTO user_game (user_id, game_id, bgg_user_rating, origin) VALUES (?, ?, ?, ?)
                 ON CONFLICT (user_id, game_id) DO UPDATE
                 SET bgg_user_rating = COALESCE(EXCLUDED.bgg_user_rating, user_game.bgg_user_rating)',
                [$user->getId(), $gameId, $rating, $origin],
            );
        }

        return ['added' => \count($ratingsByGameId) - $existing, 'existing' => $existing];
    }

    /**
     * « Je l'ai » : pose une ligne `manual` pour ce jeu. Idempotent, sûr en concurrence (clé unique) : un jeu déjà présent
     * garde son origine et sa note.
     *
     * @return bool vrai si la ligne vient d'être créée
     */
    public function addManual(User $user, int $gameId): bool
    {
        return 1 === (int) $this->conn->executeStatement(
            'INSERT INTO user_game (user_id, game_id, origin) VALUES (?, ?, ?) ON CONFLICT (user_id, game_id) DO NOTHING',
            [$user->getId(), $gameId, self::ORIGIN_MANUAL],
        );
    }

    /**
     * « Je ne l'ai plus » : supprime la ligne, quelle que soit son origine. Idempotent.
     *
     * @return bool vrai si une ligne a été supprimée
     */
    public function remove(User $user, int $gameId): bool
    {
        return (int) $this->conn->executeStatement(
            'DELETE FROM user_game WHERE user_id = ? AND game_id = ?',
            [$user->getId(), $gameId],
        ) > 0;
    }

    /**
     * Retire de la ludothèque d'un joueur les jeux venus d'un import (`bgg`, `myludo`), notes personnelles comprises ;
     * les jeux saisis à la main (`manual`) restent.
     *
     * @return array{removed: int, kept: int}
     */
    public function clearForUser(User $user): array
    {
        $removed = (int) $this->conn->executeStatement(
            'DELETE FROM user_game WHERE user_id = ? AND origin IN (?, ?)',
            [$user->getId(), self::ORIGIN_BGG, self::ORIGIN_MYLUDO],
        );
        $kept = (int) $this->conn->fetchOne('SELECT COUNT(*) FROM user_game WHERE user_id = ?', [$user->getId()]);

        return ['removed' => $removed, 'kept' => $kept];
    }
}
