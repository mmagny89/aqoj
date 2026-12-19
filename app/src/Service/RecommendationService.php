<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Entity\User;
use App\Repository\GameRepository;
use App\Repository\GameSessionRepository;
use App\Repository\UserGameRepository;
use Doctrine\DBAL\Connection;

class RecommendationService
{
    /** Fenêtre « jeux récents » : l'année courante et les quatre précédentes. Valeur unique pour tout le service. */
    private const RECENT_YEARS = 5;

    /** Plus petit nombre de votes qu'une nouveauté doit avoir pour être proposée. */
    private const RECENT_MIN_VOTES = 100;

    /** Points de score ajoutés à un jeu paru cette année ; décroît linéairement jusqu'à 5 ans. */
    private const RECENT_MAX_BONUS = 25;

    /** Complexité BGG (1-5) au plus : un jeu qu'on explique en cinq minutes autour d'une table. */
    private const EASY_MAX_COMPLEXITY = 2.5;

    /**
     * Niveaux de difficulté choisis sur l'accueil, en poids BGG (1 à 5) : [exclu, inclus].
     * null = pas de borne.
     */
    public const DIFFICULTY_BANDS = [
        'light' => [null, 2.0],
        'medium' => [2.0, 3.0],
        'heavy' => [3.0, null],
    ];

    /** Un jeu n'est « joué par les autres membres » qu'à partir de ce nombre de joueurs distincts : jamais le choix d'une seule personne. */
    private const POPULAR_MIN_PLAYERS = 2;

    /** Nombre de jeux « bof » partageant une famille pour qu'elle sorte du profil déduit. */
    private const AVOIDED_MIN_GAMES = 3;

    /** Retours qui écartent un jeu des propositions (un jeu qu'on veut essayer, lui, reste proposé). */
    private const EXCLUDING_VERDICTS = "'not_interested'";

    /** Retours qui comptent comme un goût : les mécaniques du jeu entrent dans le profil et dans « parce que vous avez aimé ». */
    private const POSITIVE_VERDICTS = "'played_liked', 'want_to_play'";

    /** Jeux aimés comparés à chaque proposition pour la phrase « parce que vous avez aimé… » ; ressemblance minimale (comme `findSimilar`). */
    private const EXPLAIN_LIKED_GAMES = 12;
    private const EXPLAIN_MIN_SIMILARITY = 25;

    /** Époques de l'accueil, dans l'ordre des onglets : [année min, année max]. Les `HOME_DECADES_EAGER` premières partent avec la page. */
    private const HOME_DECADES = [
        '2020s' => [2020, null],
        '2010s' => [2010, 2019],
        '2000s' => [2000, 2009],
        '1990s' => [1990, 1999],
        'Classiques' => [null, 1989],
    ];
    private const HOME_DECADES_EAGER = 3;

    public function __construct(
        private readonly GameRepository $gameRepository,
        private readonly GameSessionRepository $sessionRepository,
        private readonly UserGameRepository $userGameRepository,
        private readonly Connection $conn,
        private readonly ProfileCache $profileCache,
    ) {
    }

    /**
     * Bornes de poids BGG du niveau `difficulty` des critères ; [null, null] sans niveau (ou inconnu).
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function difficultyBand(array $criteria): array
    {
        $level = $criteria['difficulty'] ?? null;

        return \is_string($level) ? (self::DIFFICULTY_BANDS[$level] ?? [null, null]) : [null, null];
    }

    /**
     * Recommande des jeux depuis la collection de l'utilisateur.
     *
     * Critères de filtrage (durs) :
     *   - collection de l'utilisateur uniquement
     *   - nombre de joueurs (si fourni)
     *   - durée max (si fournie)
     *   - verbes d'action et familles grand public (si fournis)
     *
     * Scoring : personnel > qualité > durée
     */
    public function recommend(User $user, array $criteria): array
    {
        [$minComplexity, $maxComplexity] = $this->difficultyBand($criteria);
        $players = isset($criteria['players']) && $criteria['players'] > 0
            ? (int) $criteria['players'] : null;
        $maxTime = isset($criteria['maxTime']) && $criteria['maxTime'] > 0
            ? (int) $criteria['maxTime'] : null;
        $families = (array) ($criteria['families'] ?? []);
        $categories = (array) ($criteria['categories'] ?? []);

        $games = $this->gameRepository->findUserCollectionForRecommendation(
            $user,
            $players,
            $maxTime,
            $families,
            $categories,
            $minComplexity,
            $maxComplexity,
            $criteria['context'] ?? null,
        );

        if (empty($games)) {
            return [];
        }

        // Une seule requête pour toutes les stats de sessions et les notes BGG
        $sessionStats = $this->sessionRepository->getStatsForUser($user);
        $bggUserRatings = $this->userGameRepository->getBggUserRatings($user);

        $now = new \DateTimeImmutable();

        $scored = array_map(function (Game $game) use ($sessionStats, $bggUserRatings, $maxTime, $now) {
            $stats = $sessionStats[$game->getId()] ?? null;
            $bggUserRating = $bggUserRatings[$game->getId()] ?? null;
            $score = $this->computeScore($game, $stats, $bggUserRating, $maxTime, $now);

            return [
                'game' => $game,
                'score' => $score,
                'reason' => $this->buildReason($game, $stats, $bggUserRating, $now),
            ];
        }, $games);

        // Exclure les jeux détestés (score très négatif)
        $scored = array_filter($scored, static fn ($r) => $r['score'] > -50);

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Recommande des jeux hors collection — découverte.
     * Avec `$library`, ne propose que les jeux de la ludothèque de l'association et des membres (collection du joueur comprise).
     * Scoring simplifié : qualité BGG + adéquation durée.
     * Pas d'historique personnel (jamais joué par définition).
     */
    public function recommendDiscover(User $user, array $criteria, bool $library = false): array
    {
        [$minComplexity, $maxComplexity] = $this->difficultyBand($criteria);
        $players = isset($criteria['players']) && $criteria['players'] > 0 ? (int) $criteria['players'] : null;
        $maxTime = isset($criteria['maxTime']) && $criteria['maxTime'] > 0 ? (int) $criteria['maxTime'] : null;
        $families = (array) ($criteria['families'] ?? []);
        $categories = (array) ($criteria['categories'] ?? []);

        $currentYear = (int) date('Y');
        // `showHidden` : l'option « afficher les masqués » de la liste (« pas intéressé » seulement).
        $excludeIds = !empty($criteria['showHidden']) ? [] : $this->getFeedbackGameIds($user);

        // Triée par note brute, la réserve générale ne contient presque que des classiques : on y ajoute
        // un second lot de jeux récents, sinon aucune nouveauté n'atteindrait jamais le classement.
        $general = $this->gameRepository->findDiscoverForRecommendation(
            $user, $players, $maxTime, $families,
            limit: 300,
            excludeIds: $excludeIds,
            categoryKeys: $categories,
            library: $library,
            maxComplexity: $maxComplexity,
            minComplexity: $minComplexity,
            context: $criteria['context'] ?? null,
        );
        $recentPool = $this->gameRepository->findDiscoverForRecommendation(
            $user, $players, $maxTime, $families,
            limit: 100,
            minYear: $this->recentFromYear($currentYear),
            excludeIds: $excludeIds,
            categoryKeys: $categories,
            minVotes: self::RECENT_MIN_VOTES,
            library: $library,
            maxComplexity: $maxComplexity,
            minComplexity: $minComplexity,
            context: $criteria['context'] ?? null,
        );

        $games = [];
        foreach ([...$general, ...$recentPool] as $game) {
            $games[$game->getId()] = $game;
        }

        if (empty($games)) {
            return [];
        }

        $scored = array_map(function (Game $game) use ($maxTime, $currentYear) {
            $score = $this->recencyBonus($game, $currentYear);
            $rating = $this->qualityRating($game, $currentYear);

            // Qualité continue : 0 point à 6,5, 40 points dès 8,0 (plus de palier qui départage deux jeux à 0,01 près).
            $score += max(0.0, min(40.0, ($rating - 6.5) * 40 / 1.5));

            if (null !== $maxTime && $game->getPlayingTime() > 0) {
                $ratio = $game->getPlayingTime() / $maxTime;
                if ($ratio <= 0.6) {
                    $score += 10;
                } elseif ($ratio <= 0.8) {
                    $score += 7;
                } elseif ($ratio <= 1.0) {
                    $score += 3;
                }
            } elseif (0 === $game->getPlayingTime()) {
                $score += 5;
            }

            // La note BGG est déjà sur la carte : aucune raison à redire dans le catalogue.
            return ['game' => $game, 'score' => $score, 'reason' => ''];
        }, $games);

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Recommandations page d'accueil — hors collection, basées sur le profil mécanique de l'utilisateur.
     *
     * Retourne :
     *   - `families`  : les 4 verbes ou familles grand public les plus joués
     *   - `recent`    : top 10 jeux récents (≥ année courante - 3) correspondant au profil
     *   - `byDecade`  : tableau ['2020s' => [...], '2010s' => [...], ...] 10 par décennie, tirés parmi les 30 premiers
     *   - `coldStart` : true quand ni l'historique ni le questionnaire ne donnent de profil ;
     *                   `recent` propose alors des nouveautés accessibles, sans filtre de mécanique
     *   - `declared`  : goûts déclarés par le joueur (pour préremplir le questionnaire)
     *   - `hasHistory` : false tant que ni ludothèque ni partie n'existent (l'accueil invite à importer ou saisir)
     */
    public function recommendHomeDiscover(User $user, bool $library = false): array
    {
        // 1. Profil (gardé une heure par `ProfileCache`) : goûts déclarés, puis jeux notés ou toute la collection
        $profile = $this->profile($user);
        $declared = $profile['declared'];
        $topFamilies = $profile['top'];
        // Rééditions de jeux possédés : un seul calcul pour les nouveautés et toutes les époques.
        $reeditions = $this->gameRepository->findReeditionIdsOfOwned($user);

        if (empty($topFamilies)) {
            return [
                'families' => [],
                'recent' => $this->newReleases($user, $reeditions),
                'byDecade' => [],
                'lazyDecades' => [],
                'coldStart' => true,
                'declared' => $declared,
                'hasHistory' => $this->hasHistory($user),
            ];
        }

        // 2. Nouveautés BGG, hors ludothèque du joueur
        $recent = $this->newReleases($user, $reeditions);

        // 3. Les époques les plus visibles tout de suite ; les autres se chargent à la demande (`recommendHomeDecades`).
        $eager = \array_slice(array_keys(self::HOME_DECADES), 0, self::HOME_DECADES_EAGER);
        $lazy = \array_slice(array_keys(self::HOME_DECADES), self::HOME_DECADES_EAGER);

        return [
            'families' => $topFamilies,
            'recent' => $recent,
            'byDecade' => $this->decadeLists($user, $topFamilies, $eager, $library, $reeditions),
            'lazyDecades' => $lazy,
            'coldStart' => false,
            'declared' => $declared,
            'hasHistory' => $this->hasHistory($user),
        ];
    }

    /**
     * Époques demandées après coup (celles que `recommendHomeDiscover` laisse en `lazyDecades`).
     *
     * @param list<string> $labels
     *
     * @return array<string, array<array{game: Game, score: float, reason: string}>>
     */
    public function recommendHomeDecades(User $user, array $labels, bool $library = false): array
    {
        $topFamilies = $this->profile($user)['top'];
        if (empty($topFamilies)) {
            return [];
        }

        return $this->decadeLists($user, $topFamilies, array_values(array_intersect(array_keys(self::HOME_DECADES), $labels)), $library, $this->gameRepository->findReeditionIdsOfOwned($user));
    }

    /**
     * Dix jeux au hasard parmi les 30 mieux classés de chaque époque demandée.
     *
     * @param list<string> $topFamilies
     * @param list<string> $labels
     * @param list<int>    $reeditions  rééditions de jeux possédés, déjà calculées
     *
     * @return array<string, array<array{game: Game, score: float, reason: string}>>
     */
    private function decadeLists(User $user, array $topFamilies, array $labels, bool $library, array $reeditions): array
    {
        if ([] === $labels) {
            return [];
        }

        // Jeux à exclure : détestés, et rééditions de jeux possédés (calculées une fois pour toutes les époques).
        $excludeIds = array_values(array_unique([
            ...$this->getDislikedGameIds($user),
            ...($library ? [] : $reeditions),
        ]));

        $byDecade = [];
        foreach ($labels as $label) {
            [$min, $max] = self::HOME_DECADES[$label];

            $games = $this->gameRepository->findDiscoverForRecommendation(
                $user,
                players: null,
                maxTime: null,
                familyKeys: $library ? [] : $topFamilies,
                limit: 40,
                minYear: $min,
                maxYear: $max,
                excludeIds: $excludeIds,
                baseGamesOnly: true,
                library: $library,
                reeditionsExcluded: true,
            );

            if (empty($games)) {
                continue;
            }

            $scored = $this->pickRandom($this->scoreGames($games, $topFamilies, recentBoost: false), 30, 10);
            if (!empty($scored)) {
                $byDecade[$label] = $scored;
            }
        }

        return $byDecade;
    }

    /** Le joueur a-t-il au moins un jeu en ludothèque ou une partie enregistrée ? Sinon l'accueil l'invite à en fournir. */
    private function hasHistory(User $user): bool
    {
        return (bool) $this->conn->fetchOne(
            'SELECT EXISTS (SELECT 1 FROM user_game WHERE user_id = ?) OR EXISTS (SELECT 1 FROM game_session WHERE user_id = ?)',
            [$user->getId(), $user->getId()],
        );
    }

    /**
     * Tire `$count` éléments au hasard parmi les `$pool` premiers d'une liste déjà classée : la page d'accueil
     * propose d'autres jeux à chaque chargement sans descendre dans les mal classés.
     *
     * @template T
     *
     * @param list<T> $ranked
     *
     * @return list<T>
     */
    private function pickRandom(array $ranked, int $pool, int $count): array
    {
        $candidates = \array_slice(array_values($ranked), 0, $pool);
        shuffle($candidates);

        return \array_slice($candidates, 0, $count);
    }

    /**
     * Une sélection de 10 nouveautés BGG, parmi les 30 plus suivies : jeux de base parus récemment ou à paraître, les plus suivis par les votants,
     * que le joueur n'a pas déjà. Indépendant des goûts et du périmètre (ludothèque ou catalogue) : c'est ce qui se passe sur BGG.
     *
     * Dix jeux tirés au hasard parmi les trente plus votés.
     *
     * « Récemment » = l'année en cours (et la précédente jusqu'en juin, pour ne pas vider la liste en janvier) ;
     * « à paraître » = jusqu'à l'année prochaine incluse. Classement par nombre de votes, la mesure d'intérêt que
     * le catalogue conserve ; un jeu à moins de 6/10 de moyenne est écarté.
     *
     * @return array<array{game: Game, score: float, reason: string}>
     */
    private function newReleases(User $user, ?array $reeditions = null): array
    {
        $currentYear = (int) date('Y');
        $fromYear = (int) date('n') <= 6 ? $currentYear - 1 : $currentYear;
        // Les 30 plus suivies, dont 10 au hasard : d'autres nouveautés à chaque chargement.
        $excluded = array_flip($this->getFeedbackGameIds($user));
        $pool = array_filter(
            $this->gameRepository->findNewReleases($user, $fromYear, $currentYear + 1, 30, $reeditions),
            static fn (Game $game): bool => !isset($excluded[$game->getId()]),
        );
        $games = $this->pickRandom($pool, 30, 10);

        // Aucune raison : le tag « Nouveauté » / « À paraître » de la carte (Game::getRelease) dit déjà tout.
        return array_map(
            static fn (Game $game): array => ['game' => $game, 'score' => (float) ($game->getUsersRated() ?? 0), 'reason' => ''],
            $games,
        );
    }

    /** Goûts que le joueur a déclarés lui-même (questionnaire de l'accueil). */
    private function getDeclaredFamilies(User $user): array
    {
        $raw = $this->conn->fetchOne('SELECT declared_families FROM user_preference WHERE user_id = ?', [$user->getId()]);
        $families = false === $raw ? [] : json_decode((string) $raw, true);

        return \is_array($families) ? array_values(array_filter($families, 'is_string')) : [];
    }

    /**
     * Idées pour la table du soir (nombre de joueurs et durée choisis sur l'accueil).
     *
     *   - `easy`    : jeux de base abordables du catalogue, nouveautés favorisées
     *   - `popular` : ce que les autres membres ont joué dans l'année (au moins deux joueurs distincts)
     *
     * @return array{easy: array, popular: array}
     */
    public function recommendTonight(User $user, ?int $players, ?int $maxTime, bool $library = false, ?string $difficulty = null): array
    {
        [$minComplexity, $maxComplexity] = self::DIFFICULTY_BANDS[$difficulty ?? ''] ?? [null, self::EASY_MAX_COMPLEXITY];
        $currentYear = (int) date('Y');
        $excludeIds = $this->getDislikedGameIds($user);

        $pool = [];
        foreach ([
            ['limit' => 60, 'minYear' => null, 'minVotes' => 300],
            ['limit' => 40, 'minYear' => $this->recentFromYear($currentYear), 'minVotes' => self::RECENT_MIN_VOTES],
        ] as $lot) {
            $games = $this->gameRepository->findDiscoverForRecommendation(
                $user, $players, $maxTime,
                limit: $lot['limit'],
                minYear: $lot['minYear'],
                excludeIds: $excludeIds,
                baseGamesOnly: true,
                maxComplexity: $maxComplexity,
                minVotes: $lot['minVotes'],
                library: $library,
                minComplexity: $minComplexity,
            );
            foreach ($games as $game) {
                $pool[$game->getId()] = $game;
            }
        }

        $easy = array_map(function (Game $game) use ($currentYear, $difficulty): array {
            // Avec un niveau choisi, le poids figure déjà sur la carte (points) : rien à ajouter.
            $reason = null === $difficulty ? 'Facile à aborder' : '';

            return [
                'game' => $game,
                'score' => $this->qualityRating($game, $currentYear) * 5 + $this->recencyBonus($game, $currentYear),
                'reason' => $reason,
            ];
        }, array_values($pool));
        usort($easy, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return [
            'easy' => $this->pickRandom($easy, 30, 10),
            'popular' => $this->popularAmongMembers($user, $players, $maxTime, $excludeIds, $library, $difficulty),
        ];
    }

    /**
     * Jeux de base les plus joués par les autres membres sur douze mois. Seuls des totaux sortent :
     * jamais qui a joué, et rien tant que deux joueurs distincts ne l'ont pas joué.
     */
    private function popularAmongMembers(User $user, ?int $players, ?int $maxTime, array $excludeIds, bool $library, ?string $difficulty = null): array
    {
        $conditions = [
            'gs.user_id IS NOT NULL',
            'gs.user_id <> ?',
            "gs.played_at >= NOW() - INTERVAL '365 days'",
            'g.is_expansion = false',
        ];
        $params = [$user->getId()];

        if ($library) {
            $conditions[] = GameRepository::IN_LIBRARY;
        }
        if (null !== $players) {
            $conditions[] = 'g.min_players <= ? AND g.max_players >= ?';
            array_push($params, $players, $players);
        }
        if (null !== $maxTime) {
            $conditions[] = '(g.playing_time <= ? OR g.playing_time = 0)';
            $params[] = $maxTime;
        }
        if (isset(self::DIFFICULTY_BANDS[$difficulty ?? ''])) {
            [$min, $max] = self::DIFFICULTY_BANDS[$difficulty];
            $conditions[] = 'g.complexity > ?';
            $params[] = $min ?? 0;
            if (null !== $max) {
                $conditions[] = 'g.complexity <= ?';
                $params[] = $max;
            }
        }
        if ([] !== $excludeIds) {
            $conditions[] = 'g.id NOT IN ('.implode(',', array_fill(0, \count($excludeIds), '?')).')';
            array_push($params, ...$excludeIds);
        }
        $params[] = self::POPULAR_MIN_PLAYERS;

        $rows = $this->conn->fetchAllAssociative(
            'SELECT gs.game_id, COUNT(DISTINCT gs.user_id) AS players, COUNT(*) AS sessions
             FROM game_session gs
             JOIN game g ON g.id = gs.game_id
             WHERE '.implode(' AND ', $conditions).'
             GROUP BY gs.game_id
             HAVING COUNT(DISTINCT gs.user_id) >= ?
             ORDER BY players DESC, sessions DESC, gs.game_id
             LIMIT 20',
            $params
        );
        if ([] === $rows) {
            return [];
        }

        $games = [];
        foreach ($this->gameRepository->findBy(['id' => array_column($rows, 'game_id')]) as $game) {
            $games[$game->getId()] = $game;
        }

        $popular = [];
        foreach ($rows as $row) {
            $game = $games[(int) $row['game_id']] ?? null;
            if (null !== $game) {
                $popular[] = ['game' => $game, 'reason' => 'Joué par '.$row['players'].' membres cette année'];
            }
        }

        return $this->pickRandom($popular, 20, 10);
    }

    /**
     * Le profil du membre (quatre verbes ou familles au plus) : goûts déclarés, puis déduits de ses notes, parties et retours.
     *
     * @return list<string>
     */
    /**
     * Profil du membre, gardé une heure (`ProfileCache`, effacé à chaque écriture qui le change) : goûts déclarés, les
     * quatre clés du profil, et les jeux aimés de « Pourquoi ce jeu ? ».
     *
     * @return array{declared: list<string>, top: list<string>, liked: list<int>}
     */
    private function profile(User $user): array
    {
        /** @var array{declared: list<string>, top: list<string>, liked: list<int>} $profile */
        $profile = $this->profileCache->get((int) $user->getId(), function () use ($user): array {
            $declared = $this->getDeclaredFamilies($user);

            return [
                'declared' => $declared,
                'top' => $this->getUserTopFamilies($user, $declared),
                'liked' => $this->likedGameIds($user),
            ];
        });

        return $profile;
    }

    public function memberProfile(User $user): array
    {
        return $this->profile($user)['top'];
    }

    /**
     * Même règle pour qui n'a pas de compte (invité, F24) : les quatre clés les plus fréquentes de ses jeux aimés.
     * À fréquence égale, l'ordre d'apparition l'emporte.
     *
     * @param list<list<string>> $likedGamesKeys les clés de chaque jeu aimé
     *
     * @return list<string>
     */
    public static function profileFromLiked(array $likedGamesKeys): array
    {
        $counts = array_count_values(array_merge([], ...array_map('array_unique', $likedGamesKeys)));
        arsort($counts);

        return \array_slice(array_map('strval', array_keys($counts)), 0, 4);
    }

    /** Les 4 verbes ou familles grand public du profil : goûts déclarés d'abord, puis ceux des jeux aimés. */
    private function getUserTopFamilies(User $user, array $declared = []): array
    {
        // Les jeux « j'ai joué, et j'aime » ou « j'aimerais jouer » comptent comme des jeux aimés.
        $positiveFamilies = "SELECT jsonb_array_elements_text(g.action_verbs::jsonb || g.audience_families::jsonb) AS family_key
                 FROM game_feedback f
                 JOIN game g ON g.id = f.game_id
                 WHERE f.user_id = ? AND f.source = 'user' AND f.verdict IN (".self::POSITIVE_VERDICTS.") AND (g.action_verbs::text != '[]' OR g.audience_families::text != '[]')";

        // Priorité 1 : jeux bien notés sur BGG (>= 6) — signal fort "j'aime"
        $rows = $this->conn->fetchAllAssociative(
            "SELECT family_key, COUNT(*) AS cnt
             FROM (
                 SELECT jsonb_array_elements_text(g.action_verbs::jsonb || g.audience_families::jsonb) AS family_key
                 FROM user_game_rating_effective r
                 JOIN game g ON g.id = r.game_id
                 WHERE r.user_id = ?
                   AND r.rating >= 6
                   AND (g.action_verbs::text != '[]' OR g.audience_families::text != '[]')
                 UNION ALL
                 ".$positiveFamilies.'
             ) sub
             GROUP BY family_key
             ORDER BY cnt DESC
             LIMIT 4',
            [$user->getId(), $user->getId()]
        );

        $families = array_column($rows, 'family_key');

        // Priorité 2 : parties aimées (rating = 5) — si pas assez de notes BGG
        if (empty($families)) {
            $rows = $this->conn->fetchAllAssociative(
                "SELECT family_key, COUNT(*) AS cnt
                 FROM (
                     SELECT jsonb_array_elements_text(g.action_verbs::jsonb || g.audience_families::jsonb) AS family_key
                     FROM game_session gs
                     JOIN game g ON g.id = gs.game_id
                     WHERE gs.user_id = ?
                       AND gs.rating = 5
                       AND (g.action_verbs::text != '[]' OR g.audience_families::text != '[]')
                     UNION ALL
                     ".$positiveFamilies.'
                 ) sub
                 GROUP BY family_key
                 ORDER BY cnt DESC
                 LIMIT 4',
                [$user->getId(), $user->getId()]
            );
            $families = array_column($rows, 'family_key');
        }

        // Les familles de jeux « déjà joué, bof » ne se déduisent plus de l'historique (un goût déclaré les garde).
        $avoided = $this->getAvoidedFamilies($user);
        $families = array_values(array_diff($families, $avoided));

        // Les goûts déclarés passent devant : un choix explicite vaut mieux qu'une déduction, et l'historique
        // complète ce que le joueur n'a pas dit (jusqu'à quatre familles).
        $families = \array_slice(array_values(array_unique([...$declared, ...$families])), 0, 4);

        // Fallback : collection entière (hors jeux explicitement détestés)
        if (empty($families)) {
            $rows = $this->conn->fetchAllAssociative(
                "SELECT family_key, COUNT(*) AS cnt
                 FROM (
                     SELECT jsonb_array_elements_text(g.action_verbs::jsonb || g.audience_families::jsonb) AS family_key
                     FROM user_game ug
                     JOIN game g ON g.id = ug.game_id
                     LEFT JOIN user_game_rating_effective r ON r.user_id = ug.user_id AND r.game_id = ug.game_id
                     WHERE ug.user_id = ?
                       AND (r.rating IS NULL OR r.rating >= 5)
                       AND (g.action_verbs::text != '[]' OR g.audience_families::text != '[]')
                 ) sub
                 GROUP BY family_key
                 ORDER BY cnt DESC
                 LIMIT 4",
                [$user->getId()]
            );
            $families = array_values(array_diff(array_column($rows, 'family_key'), $avoided));
        }

        return $families;
    }

    /** IDs des jeux explicitement détestés (note BGG < 5, session avec rating = 1) ou écartés par un retour du joueur. */
    private function getDislikedGameIds(User $user): array
    {
        $rows = $this->conn->fetchFirstColumn(
            "SELECT DISTINCT game_id FROM (
                 SELECT r.game_id FROM user_game_rating_effective r
                 WHERE r.user_id = ? AND r.rating < 5
                 UNION
                 SELECT gs.game_id FROM game_session gs
                 WHERE gs.user_id = ? AND gs.rating = 1
                 UNION
                 SELECT f.game_id FROM game_feedback f
                 WHERE f.user_id = ? AND f.source = 'user' AND f.verdict IN (".self::EXCLUDING_VERDICTS.')
             ) sub',
            [$user->getId(), $user->getId(), $user->getId()]
        );

        return array_map('intval', $rows);
    }

    /** Jeux que le joueur a écartés (« pas intéressé ») : plus proposés, sauf si la liste demande les masqués. */
    private function getFeedbackGameIds(User $user): array
    {
        return array_map('intval', $this->conn->fetchFirstColumn(
            "SELECT game_id FROM game_feedback WHERE user_id = ? AND source = 'user' AND verdict IN (".self::EXCLUDING_VERDICTS.')',
            [$user->getId()]
        ));
    }

    /**
     * Le retour courant du joueur sur chaque jeu (`not_interested`, `played_meh`, `want_to_play`, `played_liked`),
     * pour que la carte montre le bouton enfoncé.
     *
     * @return array<int, string>
     */
    public function feedbackMap(User $user): array
    {
        $map = [];
        foreach ($this->conn->fetchAllKeyValue('SELECT game_id, verdict FROM game_feedback WHERE user_id = ?', [$user->getId()]) as $id => $verdict) {
            $map[(int) $id] = (string) $verdict;
        }

        return $map;
    }

    /**
     * Familles que le joueur évite : celles d'au moins trois jeux « déjà joué, bof ». Elles sortent du profil déduit
     * de l'historique ; seul un goût déclaré les y remet.
     *
     * @return list<string>
     */
    private function getAvoidedFamilies(User $user): array
    {
        return array_map('strval', $this->conn->fetchFirstColumn(
            "SELECT family_key FROM (
                 SELECT jsonb_array_elements_text(g.action_verbs::jsonb || g.audience_families::jsonb) AS family_key
                 FROM game_feedback f
                 JOIN game g ON g.id = f.game_id
                 WHERE f.user_id = ? AND f.verdict = 'played_meh' AND (g.action_verbs::text != '[]' OR g.audience_families::text != '[]')
             ) sub
             GROUP BY family_key
             HAVING COUNT(*) >= ".self::AVOIDED_MIN_GAMES,
            [$user->getId()]
        ));
    }

    /**
     * De quoi expliquer une proposition : « parce que vous avez aimé X, et que vous aimez les mécaniques Y ».
     * Le profil et les jeux aimés sont lus une fois ; la fonction rendue se joue pour chaque jeu proposé.
     *
     * `liked` = le jeu aimé (note BGG ou MyLudo ≥ 7, partie aimée) le plus ressemblant, à partir de `EXPLAIN_MIN_SIMILARITY` ;
     * `families` = ses familles de mécaniques qui font partie du profil du joueur. Rien à dire = null.
     *
     * @return \Closure(Game): (array{liked: ?array{id: int, name: string}, families: list<string>}|null)
     */
    public function explainer(User $user): \Closure
    {
        $cached = $this->profile($user);
        $profile = $cached['top'];
        $ids = $cached['liked'];
        $liked = [] === $ids ? [] : $this->gameRepository->findBy(['id' => array_map('intval', $ids)]);

        return function (Game $game) use ($profile, $liked): ?array {
            $families = array_values(array_intersect($profile, self::taxonomyKeys($game)));

            $best = null;
            $bestScore = self::EXPLAIN_MIN_SIMILARITY - 1;
            foreach ($liked as $candidate) {
                if ($candidate->getId() === $game->getId()) {
                    continue;
                }
                $score = $this->computeSimilarity($candidate, $game);
                if ($score > $bestScore) {
                    $best = $candidate;
                    $bestScore = $score;
                }
            }

            if (null === $best && [] === $families) {
                return null;
            }

            return [
                'liked' => null === $best ? null : ['id' => $best->getId(), 'name' => $best->getName()],
                'families' => $families,
                'labels' => array_map(static fn (string $key): string => self::taxonomyLabel($key), $families),
            ];
        };
    }

    /** @return list<int> */
    private function likedGameIds(User $user): array
    {
        $ids = $this->conn->fetchFirstColumn(
            "SELECT game_id FROM (
                 SELECT r.game_id, r.rating AS score
                 FROM user_game_rating_effective r JOIN game g ON g.id = r.game_id
                 WHERE r.user_id = ? AND r.rating >= 7 AND g.is_expansion = false
                 UNION ALL
                 SELECT gs.game_id, 10 AS score
                 FROM game_session gs JOIN game g ON g.id = gs.game_id
                 WHERE gs.user_id = ? AND gs.rating = 5 AND g.is_expansion = false
                 UNION ALL
                 SELECT f.game_id, 10 AS score
                 FROM game_feedback f JOIN game g ON g.id = f.game_id
                 WHERE f.user_id = ? AND f.source = 'user' AND f.verdict IN (".self::POSITIVE_VERDICTS.') AND g.is_expansion = false
             ) sub
             GROUP BY game_id
             ORDER BY MAX(score) DESC, game_id
             LIMIT '.self::EXPLAIN_LIKED_GAMES,
            [$user->getId(), $user->getId(), $user->getId()]
        );

        return array_map('intval', $ids);
    }

    /**
     * Score une liste de jeux selon l'overlap avec le profil + note BGG.
     *
     * @param Game[]   $games
     * @param string[] $topFamilies
     */
    private function scoreGames(array $games, array $topFamilies, bool $recentBoost): array
    {
        $currentYear = (int) date('Y');

        $scored = array_map(function (Game $game) use ($topFamilies, $recentBoost, $currentYear): array {
            $gameFamilies = self::taxonomyKeys($game);
            $overlap = \count(array_intersect($topFamilies, $gameFamilies));
            $rating = $this->qualityRating($game, $currentYear);
            $year = $game->getYearPublished();

            $score = ($overlap * 15) + ($rating * 3);

            if ($rating >= 8.0) {
                $score += 20;
            } elseif ($rating >= 7.5) {
                $score += 10;
            }

            // Bonus de récence continu, réclamé seulement pour la liste des nouveautés
            if ($recentBoost) {
                $score += $this->recencyBonus($game, $currentYear);
            }

            $reason = match (true) {
                $overlap >= 3 => "Correspond à {$overlap} de vos goûts",
                2 === $overlap => 'Partage 2 de vos goûts',
                default => 'Correspond à votre style de jeu',
            };

            return ['game' => $game, 'score' => $score, 'reason' => $reason];
        }, $games);

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Ressemblance de deux jeux, de 0 à 100.
     *
     * Pondération (une mesure sans donnée des deux côtés est écartée et les autres sont rééchelonnées,
     * au lieu de valoir un « neutre » qui gonflait le score des fiches pauvres) :
     *   verbes d'action          30 %  Jaccard pondéré : un verbe structurant compte triple
     *   mécaniques BGG brutes    15 %  Jaccard
     *   catégories BGG           20 %  Jaccard
     *   complexité               15 %  écart de 2,5 points = rien en commun
     *   joueurs                  10 %  recouvrement des plages
     *   durée                    10 %  rapport entre les deux durées
     */
    public function computeSimilarity(Game $ref, Game $candidate): int
    {
        $parts = [];

        // Verbes d'action : un verbe structurant pèse 3, les autres 1. Mesure écartée dès qu'un des deux jeux n'a aucun verbe.
        $refVerbs = $ref->getActionVerbs();
        $candidateVerbs = $candidate->getActionVerbs();
        $verbScore = [] === $refVerbs || [] === $candidateVerbs
            ? null
            : $this->weightedJaccard($refVerbs, $candidateVerbs, static fn (string $verb): int => ActionVerbs::isStructurant($verb) ? 3 : 1);
        $parts[] = [30, $verbScore];
        $parts[] = [15, $this->weightedJaccard($ref->getMechanics(), $candidate->getMechanics(), static fn () => 1)];
        $parts[] = [20, $this->weightedJaccard($ref->getCategories(), $candidate->getCategories(), static fn () => 1)];

        $refComp = $ref->getComplexity();
        $canComp = $candidate->getComplexity();
        $parts[] = [15, ($refComp > 0 && $canComp > 0) ? max(0.0, 1.0 - abs($refComp - $canComp) / 2.5) : null];

        $overlapMin = max($ref->getMinPlayers(), $candidate->getMinPlayers());
        $overlapMax = min($ref->getMaxPlayers(), $candidate->getMaxPlayers());
        $unionMin = min($ref->getMinPlayers(), $candidate->getMinPlayers());
        $unionMax = max($ref->getMaxPlayers(), $candidate->getMaxPlayers());
        $parts[] = [10, $overlapMax >= $overlapMin ? ($overlapMax - $overlapMin + 1) / ($unionMax - $unionMin + 1) : 0.0];

        $refTime = $ref->getPlayingTime();
        $canTime = $candidate->getPlayingTime();
        $parts[] = [10, ($refTime > 0 && $canTime > 0) ? min($refTime, $canTime) / max($refTime, $canTime) : null];

        $weights = 0;
        $total = 0.0;
        foreach ($parts as [$w, $score]) {
            if (null !== $score) {
                $weights += $w;
                $total += $w * $score;
            }
        }

        return $weights > 0 ? (int) round($total / $weights * 100) : 0;
    }

    /**
     * Jaccard où chaque élément pèse `$weight(élément)`. Null quand les deux listes sont vides :
     * aucune information n'est une absence de mesure, pas une ressemblance nulle.
     *
     * @param list<string>          $a
     * @param list<string>          $b
     * @param callable(string): int $weight
     */
    private function weightedJaccard(array $a, array $b, callable $weight): ?float
    {
        $union = array_unique([...$a, ...$b]);
        if ([] === $union) {
            return null;
        }
        $common = array_intersect($a, $b);

        return array_sum(array_map($weight, $common)) / array_sum(array_map($weight, $union));
    }

    /**
     * Trouve les N jeux les plus similaires à un jeu donné (hors expansions).
     * Tous jeux confondus, peu importe si l'utilisateur les possède ou non.
     *
     * @return array<array{game: Game, similarity: int, reason: string}>
     */
    public function findSimilar(Game $ref, int $limit = 5): array
    {
        $candidates = $this->gameRepository->findSimilarCandidates($ref, max(400, $limit * 40));

        $scored = array_map(function (Game $candidate) use ($ref): array {
            $sim = $this->computeSimilarity($ref, $candidate);
            $rating = $this->bayesianRating($candidate->getRatingBgg(), $candidate->getUsersRated());

            // La similarité décide, mais à proximité égale un jeu connu (log des votes) et bien noté passe devant : sans cela,
            // des fiches de 100 votes aux mécaniques identiques éclipsent les jeux que le joueur reconnaîtra.
            $score = $sim + 3 * log10(max(1, $candidate->getUsersRated() ?? 1)) + $rating * 0.5;

            $reason = $this->buildSimilarReason($ref, $candidate, $sim);

            return ['game' => $candidate, 'similarity' => $sim, 'reason' => $reason, '_score' => $score];
        }, $candidates);

        // En dessous de 25 %, ce n'est plus « similaire » : mieux vaut en montrer moins.
        $scored = array_filter($scored, static fn ($r) => $r['similarity'] >= 25);
        usort($scored, static fn ($a, $b) => $b['_score'] <=> $a['_score']);

        return \array_slice(
            array_map(static fn ($r) => ['game' => $r['game'], 'similarity' => $r['similarity'], 'reason' => $r['reason']], $scored),
            0, $limit
        );
    }

    /**
     * Clés de verbes et de familles grand public d'un jeu (disjointes), celles du profil.
     *
     * @return list<string>
     */
    private static function taxonomyKeys(Game $game): array
    {
        return array_values(array_unique([...$game->getActionVerbs(), ...$game->getAudienceFamilies()]));
    }

    /** Libellé en langage courant d'un verbe ou d'une famille grand public. */
    private static function taxonomyLabel(string $key): string
    {
        return ActionVerbs::LABELS[$key] ?? AudienceFamilies::LABELS[$key] ?? $key;
    }

    private function buildSimilarReason(Game $ref, Game $candidate, int $sim): string
    {
        // Ce qu'ils ont concrètement en commun : verbes d'action d'abord, puis mécaniques BGG, sinon catégories.
        $shared = ActionVerbs::summary(array_values(array_intersect($ref->getActionVerbs(), $candidate->getActionVerbs())));
        if ([] === $shared) {
            $shared = array_values(array_intersect($ref->getMechanics(), $candidate->getMechanics()));
        }
        if ([] === $shared) {
            $shared = array_values(array_intersect($ref->getCategories(), $candidate->getCategories()));
        }

        $parts = [];
        if ([] !== $shared) {
            $parts[] = 'en commun : '.implode(', ', \array_slice($shared, 0, 2));
        }

        $prefix = $sim >= 75 ? 'Très proche' : ($sim >= 55 ? 'Proche' : 'Dans le même style');

        return $prefix.($parts ? ' · '.implode(' · ', $parts) : '');
    }

    private function recentFromYear(int $currentYear): int
    {
        return $currentYear - self::RECENT_YEARS + 1;
    }

    private function isRecent(Game $game, int $currentYear): bool
    {
        $year = $game->getYearPublished();

        return null !== $year && $year >= $this->recentFromYear($currentYear);
    }

    /** De RECENT_MAX_BONUS (paru cette année) à 0 (hors de la fenêtre), sans palier. */
    private function recencyBonus(Game $game, int $currentYear): float
    {
        $year = $game->getYearPublished();
        if (null === $year) {
            return 0.0;
        }
        $age = max(0, $currentYear - $year);

        return max(0.0, self::RECENT_MAX_BONUS * (1 - $age / self::RECENT_YEARS));
    }

    /**
     * Note servant au classement. Une nouveauté n'a pas eu le temps d'accumuler des votes : lui appliquer le
     * même seuil de confiance qu'un classique la tire vers la moyenne, donc on le réduit pour elle.
     */
    private function qualityRating(Game $game, int $currentYear): float
    {
        return $this->bayesianRating(
            $game->getRatingBgg(),
            $game->getUsersRated(),
            $this->isRecent($game, $currentYear) ? 150 : 500,
        );
    }

    /**
     * Note BGG ajustée bayésienne — pénalise les jeux avec peu de votants.
     *
     * Formule : (votes * avg + C * mean) / (votes + C)
     *   C    = 500  (seuil de confiance ; 150 pour une nouveauté, voir qualityRating)
     *   mean = 6.8  (moyenne globale estimée des jeux BGG enrichis)
     */
    private function bayesianRating(?float $ratingBgg, ?int $usersRated, int $C = 500): float
    {
        if (null === $ratingBgg) {
            return 0.0;
        }
        $votes = $usersRated ?? 0;
        $mean = 6.8;

        return ($votes * $ratingBgg + $C * $mean) / ($votes + $C);
    }

    /**
     * Jeux à ressortir : pas joués depuis six mois par ce joueur. Par défaut ceux de sa collection ;
     * avec `$library`, ceux de la ludothèque de l'association et des membres, sans seuil de note.
     */
    public function findForgottenGems(User $user, bool $library = false): array
    {
        $games = $library
            ? $this->gameRepository->findLibraryGames()
            : $this->gameRepository->findUserCollectionForRecommendation($user, null, null);

        // Une extension ne s'« oublie » pas : on ressort les jeux de base.
        $games = array_values(array_filter($games, static fn (Game $g) => !$g->isExpansion()));
        if (empty($games)) {
            return [];
        }

        $sessionStats = $this->sessionRepository->getStatsForUser($user);
        // Une note personnelle (BGG ou MyLudo) prouve que le jeu a été joué : il n'est pas « oublié », on ne sait pas
        // quand on y a joué. Seuls restent les jeux sans note (jamais joués, ou dont la dernière partie enregistrée est ancienne).
        $userRatings = $this->userGameRepository->getBggUserRatings($user);
        $now = new \DateTimeImmutable();
        $threshold = $now->modify('-180 days');

        $gems = [];
        foreach ($games as $game) {
            if (($userRatings[$game->getId()] ?? 0) > 0) {
                continue;
            }

            $stats = $sessionStats[$game->getId()] ?? null;
            $lastPlayed = $stats['lastPlayedAt'] ?? null;

            $isOldOrNeverPlayed = null === $lastPlayed || $lastPlayed < $threshold;
            $isNotDisliked = ($stats['worstRating'] ?? null) !== 1;
            $hasGoodRating = $library || ($game->getRatingBgg() ?? 0) >= 7.0;

            if ($isOldOrNeverPlayed && $isNotDisliked && $hasGoodRating) {
                $gems[] = [
                    'game' => $game,
                    'reason' => $this->buildForgottenReason($stats, $library),
                ];
            }
        }

        usort($gems, static fn ($a, $b) => ($b['game']->getRatingBgg() ?? 0) <=> ($a['game']->getRatingBgg() ?? 0)
        );

        return $this->pickRandom($gems, 30, 10);
    }

    private function computeScore(Game $game, ?array $stats, ?float $bggUserRating, ?int $maxTime, \DateTimeImmutable $now): float
    {
        $score = 0.0;

        // --- Score personnel (signal le plus fort) ---
        $score += $this->personalScore($stats, $bggUserRating, $now);

        // --- Qualité BGG (tiebreaker, pas dominant) ---
        $rating = $game->getRatingBgg() ?? 0;
        if ($rating >= 8.0) {
            $score += 20;
        } elseif ($rating >= 7.0) {
            $score += 12;
        } elseif ($rating >= 6.0) {
            $score += 5;
        }

        // --- Adéquation durée (gradient) ---
        if (null !== $maxTime && $game->getPlayingTime() > 0) {
            $ratio = $game->getPlayingTime() / $maxTime;
            if ($ratio <= 0.6) {
                $score += 10;
            } elseif ($ratio <= 0.8) {
                $score += 7;
            } elseif ($ratio <= 1.0) {
                $score += 3;
            }
        // Au-delà de max → déjà exclu par le filtre
        } elseif (0 === $game->getPlayingTime()) {
            $score += 5; // durée inconnue, neutre légèrement positif
        }

        return $score;
    }

    private function personalScore(?array $stats, ?float $bggUserRating, \DateTimeImmutable $now): float
    {
        // Note personnelle BGG : signal le plus fort (1-10)
        if (null !== $bggUserRating) {
            if ($bggUserRating < 5) {
                return -50.0; // Pas aimé — écarté
            }
            $score = match (true) {
                $bggUserRating >= 9.0 => 35.0,
                $bggUserRating >= 8.0 => 25.0,
                $bggUserRating >= 7.0 => 15.0,
                $bggUserRating >= 6.0 => 5.0,
                default => -5.0,
            };

            // Bonus fraîcheur même sur jeux notés
            if (null !== $stats) {
                $lastPlayed = $stats['lastPlayedAt'];
                if (null !== $lastPlayed) {
                    $daysSince = (int) $now->diff($lastPlayed)->days;
                    if ($daysSince >= 365) {
                        $score += 20;
                    } elseif ($daysSince < 7) {
                        $score -= 20;
                    } elseif ($daysSince < 30) {
                        $score -= 10;
                    }
                }
            }

            return $score;
        }

        // Pas de note BGG — on se base sur les sessions locales
        if (null === $stats) {
            // Jamais joué — découverte
            return 15.0;
        }

        $score = 0.0;

        // Avis de l'utilisateur (sessions locales)
        if (($stats['worstRating'] ?? null) === 1) {
            return -100.0;
        }
        if (($stats['bestRating'] ?? null) === 5) {
            $score += 30;
        }

        // Fraîcheur
        $lastPlayed = $stats['lastPlayedAt'];
        if (null !== $lastPlayed) {
            $daysSince = (int) $now->diff($lastPlayed)->days;

            if ($daysSince >= 365) {
                $score += 20;
            } elseif ($daysSince >= 180) {
                $score += 10;
            } elseif ($daysSince < 7) {
                $score -= 25;
            } elseif ($daysSince < 30) {
                $score -= 15;
            }
        }

        return $score;
    }

    private function buildReason(Game $game, ?array $stats, ?float $bggUserRating, \DateTimeImmutable $now): string
    {
        $parts = [];

        if (null !== $bggUserRating) {
            $parts[] = "vous avez noté {$bggUserRating}/10";
        } elseif (null === $stats) {
            $parts[] = 'jamais joué — à découvrir';
        } elseif (($stats['worstRating'] ?? null) !== 1) {
            if (($stats['bestRating'] ?? null) === 5) {
                $parts[] = 'vous avez aimé ce jeu';
            }
            if (($stats['sessionCount'] ?? 0) > 0) {
                $count = $stats['sessionCount'];
                $parts[] = "joué {$count} fois";
            }
        }

        if (null !== $stats) {
            $lastPlayed = $stats['lastPlayedAt'];
            if (null !== $lastPlayed) {
                $daysSince = (int) $now->diff($lastPlayed)->days;
                if ($daysSince >= 365) {
                    $parts[] = 'pas joué depuis plus d\'un an';
                } elseif ($daysSince >= 180) {
                    $parts[] = 'pas joué depuis 6+ mois';
                }
            }
        }

        if (empty($parts)) {
            $parts[] = 'jeu de votre collection';
        }

        return ucfirst(implode(' · ', $parts));
    }

    /** Pourquoi ce jeu ressort : sa dernière partie enregistrée est ancienne, ou aucune n'est enregistrée. */
    private function buildForgottenReason(?array $stats, bool $library = false): string
    {
        $lastPlayed = $stats['lastPlayedAt'] ?? null;
        if (null !== $lastPlayed) {
            $months = max(1, intdiv((new \DateTimeImmutable())->diff($lastPlayed)->days, 30));

            return "Pas joué depuis {$months} mois";
        }

        return $library ? 'Aucune partie enregistrée, dans la ludothèque' : 'Aucune partie enregistrée, dans votre collection';
    }
}
