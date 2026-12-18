<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Entity\User;
use App\Repository\GameRepository;
use Doctrine\DBAL\Connection;

/**
 * F24 : recommandation de groupe. Les invités n'existent que le temps de l'appel : rien n'est écrit, et leurs
 * identifiants de jeux ne passent jamais par une requête journalisée (voir `guestProfiles`).
 *
 * Profil d'un présent = ses verbes et familles (quatre au plus). Sa similarité avec un jeu (0 à 100) = la part de
 * son profil que le jeu porte. Un profil vide (invité aux goûts inconnus) est laissé hors de la moyenne et du minimum, et interdit « Plaît à tout le monde ».
 */
class GroupRecommendationService
{
    public const MAX_RESULTS = 60;

    public const SCOPES = ['collection', 'library', 'discover'];

    /** Similarité minimale de chaque présent pour « Plaît à tout le monde » : deux clés sur un profil de quatre. */
    private const EVERYONE_MIN_SIMILARITY = 50;

    private const AVERAGE_WEIGHT = 0.6;
    private const MINIMUM_WEIGHT = 0.4;

    /** Points ajoutés à un jeu de l'association, sinon à un jeu de la ludothèque du membre. */
    private const ASSOCIATION_BONUS = 10;
    private const OWNED_BONUS = 5;

    /** Jeux comparés au plus : toute la ludothèque commune, ou les mieux notés du catalogue. */
    private const LIBRARY_POOL = 5000;
    private const CATALOGUE_POOL = 500;

    public function __construct(
        private readonly Connection $conn,
        private readonly GameRepository $gameRepository,
        private readonly RecommendationService $recommendations,
    ) {
    }

    /**
     * Profils des invités, d'après leurs jeux aimés ; null si l'un des identifiants n'est pas un jeu de base.
     *
     * La requête part de la connexion native : le journal Doctrine (actif en dev et en test) écrirait sinon les
     * identifiants choisis par les invités.
     *
     * @param list<list<int>> $guests
     *
     * @return list<list<string>>|null
     */
    public function guestProfiles(array $guests): ?array
    {
        $ids = array_values(array_unique(array_merge([], ...$guests)));
        if ([] === $ids) {
            return array_map(static fn (): array => [], $guests);
        }

        /** @var \PDO $pdo */
        $pdo = $this->conn->getNativeConnection();
        $statement = $pdo->prepare(
            'SELECT id, action_verbs, audience_families FROM game
             WHERE is_expansion = false AND id IN ('.implode(',', array_fill(0, \count($ids), '?')).')'
        );
        $statement->execute($ids);

        $keys = [];
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $keys[(int) $row['id']] = [
                ...(array) json_decode((string) $row['audience_families'], true),
                ...(array) json_decode((string) $row['action_verbs'], true),
            ];
        }
        if (\count($keys) !== \count($ids)) {
            return null;
        }

        return array_map(
            static fn (array $liked): array => RecommendationService::profileFromLiked(
                array_map(static fn (int $id): array => $keys[$id], $liked),
            ),
            $guests,
        );
    }

    /**
     * @param list<list<string>> $guestProfiles
     * @param string             $scope         `collection` (ludothèque du membre), `library` (association et membres) ou `discover` (catalogue)
     * @param bool               $expansions    true : les extensions, sinon les jeux de base
     * @param list<string>       $familyKeys    familles et verbes retenus (filtre, comme « À quoi on joue »)
     * @param list<string>       $categoryKeys  catégories BGG retenues
     *
     * @return array{items: list<array{game: Game, fit: ?string, everyone: bool}>, total: int}
     */
    public function recommend(
        User $user,
        array $guestProfiles,
        int $players,
        ?int $maxTime,
        string $scope = 'library',
        bool $expansions = false,
        ?ContextFilters $context = null,
        array $familyKeys = [],
        array $categoryKeys = [],
    ): array {
        $profiles = array_values(array_filter([$this->recommendations->memberProfile($user), ...$guestProfiles]));
        // Un invité aux goûts inconnus (profil vide) est laissé hors du calcul : on ne peut pas dire que le jeu plaît à tous.
        $unknownGuest = \in_array([], $guestProfiles, true);

        $games = $this->gameRepository->findDiscoverForRecommendation(
            $user,
            $players,
            $maxTime,
            familyKeys: $familyKeys,
            categoryKeys: $categoryKeys,
            context: $context,
            limit: 'discover' === $scope ? self::CATALOGUE_POOL : self::LIBRARY_POOL,
            excludeIds: $this->excludedIds($user, 'collection' === $scope),
            baseGamesOnly: !$expansions,
            library: 'library' === $scope,
            collection: 'collection' === $scope,
            expansionsOnly: $expansions,
        );

        $association = array_flip($this->conn->fetchFirstColumn('SELECT game_id FROM association_game'));
        $owned = array_flip($this->conn->fetchFirstColumn('SELECT game_id FROM user_game WHERE user_id = ?', [$user->getId()]));

        $ranked = [];
        foreach ($games as $game) {
            $keys = [...$game->getActionVerbs(), ...$game->getAudienceFamilies()];
            $similarities = array_map(
                static fn (array $profile): float => 100 * \count(array_intersect($profile, $keys)) / \count($profile),
                $profiles,
            );
            $minimum = [] === $similarities ? 0.0 : min($similarities);
            $score = [] === $similarities ? 0.0
                : self::AVERAGE_WEIGHT * array_sum($similarities) / \count($similarities) + self::MINIMUM_WEIGHT * $minimum;
            $score += match (true) {
                isset($association[$game->getId()]) => self::ASSOCIATION_BONUS,
                isset($owned[$game->getId()]) => self::OWNED_BONUS,
                default => 0,
            };

            $ranked[] = [
                'game' => $game,
                'score' => $score,
                'everyone' => !$unknownGuest && [] !== $similarities && $minimum >= self::EVERYONE_MIN_SIMILARITY,
            ];
        }

        // À score égal, l'ordre de la requête (note BGG décroissante) est conservé : le tri de PHP est stable.
        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $total = \count($ranked);

        return ['items' => array_map(
            static fn (array $r): array => [
                'game' => $r['game'],
                'fit' => \in_array($players, $r['game']->getBestPlayers() ?? [], true) ? "Idéal à {$players}" : null,
                'everyone' => $r['everyone'],
            ],
            \array_slice($ranked, 0, self::MAX_RESULTS),
        ), 'total' => $total];
    }

    /**
     * Jeux écartés ou déjà joués par le membre (celui-là seul : ceux des invités sont inconnus) ; `$onlyDismissed` : seulement les écartés.
     *
     * @return list<int>
     */
    private function excludedIds(User $user, bool $onlyDismissed = false): array
    {
        // Dans sa propre ludothèque, un jeu déjà joué reste jouable : seul un « pas intéressé » l'écarte.
        if ($onlyDismissed) {
            return array_map('intval', $this->conn->fetchFirstColumn(
                "SELECT game_id FROM game_feedback WHERE user_id = ? AND verdict = 'not_interested'",
                [$user->getId()],
            ));
        }

        return array_map('intval', $this->conn->fetchFirstColumn(
            "SELECT game_id FROM game_feedback WHERE user_id = ? AND verdict IN ('not_interested', 'played_liked')
             UNION
             SELECT game_id FROM game_session WHERE user_id = ?",
            [$user->getId(), $user->getId()],
        ));
    }
}
