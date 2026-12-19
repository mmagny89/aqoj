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

    /** Un jeu possédé par moins de membres n'est jamais classé d'après ce compte : à ce niveau il désignerait presque un membre. */
    public const SUGGESTION_MIN_OWNERS = 3;
    /** Sous ce nombre de votants, la note de l'association n'est pas rendue. Une seule voix suffit (choix assumé) : la note peut alors se rattacher à son auteur. */
    public const PLATFORM_RATING_MIN_VOTES = 1;
    /** 60 : divisible par 2, 3 et 4 colonnes, la dernière rangée de la grille est toujours pleine. */
    public const SUGGESTION_PAGE_SIZE = 60;

    public function __construct(private readonly Connection $conn)
    {
    }

    /** F18 : un jeu qui quitte la ludothèque emporte le volontariat à l'expliquer, dans la même opération. */
    private function withdrawUnownedExplainers(int $userId): void
    {
        $this->conn->executeStatement(
            'DELETE FROM explainer e WHERE e.user_id = ?
             AND NOT EXISTS (SELECT 1 FROM user_game ug WHERE ug.user_id = e.user_id AND ug.game_id = e.game_id)',
            [$userId],
        );
    }

    /**
     * La note d'un membre sur un jeu (F29) : la note saisie prime, sinon la note importée, sinon rien.
     * `imported` est la note importée seule (`bggUserRating` de la fiche), `rating` la note effective.
     *
     * @return array{rating: float|null, source: 'member'|'import'|null, imported: float|null}
     */
    public function ratingState(User $user, int $gameId): array
    {
        $row = $this->conn->fetchAssociative(
            'SELECT (SELECT rating FROM game_rating WHERE user_id = :u AND game_id = :g) AS member,
                    COALESCE((SELECT bgg_user_rating FROM user_game WHERE user_id = :u AND game_id = :g),
                             (SELECT rating FROM bgg_rating WHERE user_id = :u AND game_id = :g)) AS imported',
            ['u' => $user->getId(), 'g' => $gameId],
        );
        $member = null !== $row['member'] ? (float) $row['member'] : null;
        $imported = null !== $row['imported'] ? (float) $row['imported'] : null;

        return [
            'rating' => $member ?? $imported,
            'source' => null !== $member ? 'member' : (null !== $imported ? 'import' : null),
            'imported' => $imported,
        ];
    }

    /**
     * Moyenne des notes effectives des membres pour un jeu, et nombre de votants (vue `user_game_rating_effective`).
     * Sous `PLATFORM_RATING_MIN_VOTES` votants : `average` nul et `count` à 0.
     *
     * @return array{average: float|null, count: int}
     */
    public function platformRating(int $gameId): array
    {
        $row = $this->conn->fetchAssociative(
            'SELECT AVG(rating)::double precision AS average, COUNT(*) AS n FROM user_game_rating_effective WHERE game_id = :g',
            ['g' => $gameId],
        );
        $n = (int) $row['n'];
        if ($n < self::PLATFORM_RATING_MIN_VOTES) {
            return ['average' => null, 'count' => 0];
        }

        return ['average' => round((float) $row['average'], 1), 'count' => $n];
    }

    /**
     * Retourne la map [gameId => note effective] de tous les jeux notés par un utilisateur, possédés ou non
     * (F29 : note saisie, sinon note importée, par la vue `user_game_rating_effective`).
     *
     * @return array<int, float>
     */
    public function getBggUserRatings(User $user): array
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT game_id, rating FROM user_game_rating_effective WHERE user_id = ?',
            [$user->getId()]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['game_id']] = (float) $row['rating'];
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
     * Mémorise les notes BGG du joueur sur des jeux du catalogue (possédés ou non). Un jeu absent du catalogue est ignoré.
     *
     * @param array<string, float> $ratingsByBggId bggId => note
     */
    public function saveBggRatedGames(User $user, array $ratingsByBggId): void
    {
        foreach (array_chunk($ratingsByBggId, 500, true) as $chunk) {
            foreach ($chunk as $bggId => $rating) {
                $this->conn->executeStatement(
                    'INSERT INTO bgg_rating (user_id, game_id, rating)
                     SELECT ?, g.id, ? FROM game g WHERE g.bgg_id = ?
                     ON CONFLICT (user_id, game_id) DO UPDATE SET rating = EXCLUDED.rating',
                    [$user->getId(), $rating, (string) $bggId],
                );
            }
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
        return $this->conn->transactional(function () use ($user, $gameId): bool {
            $removed = (int) $this->conn->executeStatement(
                'DELETE FROM user_game WHERE user_id = ? AND game_id = ?',
                [$user->getId(), $gameId],
            ) > 0;
            $this->withdrawUnownedExplainers((int) $user->getId());

            return $removed;
        });
    }

    /**
     * Retire de la ludothèque d'un joueur les jeux venus d'un import (`bgg`, `myludo`), notes personnelles comprises ;
     * les jeux saisis à la main (`manual`) restent.
     *
     * @return array{removed: int, kept: int}
     */
    public function clearForUser(User $user): array
    {
        $removed = $this->conn->transactional(function () use ($user): int {
            $removed = (int) $this->conn->executeStatement(
                'DELETE FROM user_game WHERE user_id = ? AND origin IN (?, ?)',
                [$user->getId(), self::ORIGIN_BGG, self::ORIGIN_MYLUDO],
            );
            $this->withdrawUnownedExplainers((int) $user->getId());

            return $removed;
        });
        $kept = (int) $this->conn->fetchOne('SELECT COUNT(*) FROM user_game WHERE user_id = ?', [$user->getId()]);

        return ['removed' => $removed, 'kept' => $kept];
    }

    /**
     * Jeux de base à proposer à un membre qui construit sa ludothèque : ceux qu'il n'a pas, la ludothèque de l'association
     * d'abord, puis par nombre décroissant de membres qui les possèdent (l'appelant n'est pas compté), enfin par popularité BGG.
     * `owners` reste null sous le seuil d'anonymat et ne sert alors pas au classement. Ni nom ni identifiant de membre ne sortent.
     * Demande une ligne de plus que la page pour savoir s'il y en a une suivante.
     *
     * @return list<array{id: int, inAssociation: bool, owners: int|null}>
     */
    public function suggestions(User $user, int $page): array
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT g.id, (ag.game_id IS NOT NULL) AS in_association,
                    CASE WHEN c.n >= :min THEN c.n END AS owners
             FROM game g
             LEFT JOIN association_game ag ON ag.game_id = g.id
             LEFT JOIN (SELECT game_id, COUNT(*) AS n FROM user_game WHERE user_id <> :uid GROUP BY game_id) c ON c.game_id = g.id
             WHERE g.is_expansion = false
               AND NOT EXISTS (SELECT 1 FROM user_game mine WHERE mine.user_id = :uid AND mine.game_id = g.id)
             ORDER BY (ag.game_id IS NOT NULL) DESC,
                      COALESCE(CASE WHEN c.n >= :min THEN c.n END, 0) DESC,
                      g.users_rated DESC NULLS LAST, g.id
             LIMIT :limit OFFSET :offset',
            [
                'uid' => $user->getId(),
                'min' => self::SUGGESTION_MIN_OWNERS,
                'limit' => self::SUGGESTION_PAGE_SIZE + 1,
                'offset' => ($page - 1) * self::SUGGESTION_PAGE_SIZE,
            ],
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'inAssociation' => (bool) $r['in_association'],
            'owners' => null === $r['owners'] ? null : (int) $r['owners'],
        ], $rows);
    }

    public function countOwned(User $user): int
    {
        return (int) $this->conn->fetchOne('SELECT COUNT(*) FROM user_game WHERE user_id = ?', [$user->getId()]);
    }
}
