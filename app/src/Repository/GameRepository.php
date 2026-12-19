<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Game;
use App\Entity\User;
use App\Service\ActionVerbs;
use App\Service\AudienceFamilies;
use App\Service\ContextFilters;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

class GameRepository extends ServiceEntityRepository
{
    /** Jeu présent dans la ludothèque de l'association ou dans celle d'au moins un membre. */
    // Un seul ensemble calculé d'avance (`IN (… UNION …)`) : deux `EXISTS` reliés par OR obligeaient à balayer tout le catalogue
    // (150 ms contre 1 ms).
    public const IN_LIBRARY = 'g.id IN (SELECT ag.game_id FROM association_game ag UNION SELECT ugl.game_id FROM user_game ugl)';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Game::class);
    }

    /**
     * Conditions et paramètres des filtres de contexte (alias `g`), à empiler dans une requête native.
     *
     * @return array{0: string[], 1: array<int, mixed>}
     */
    private function contextSql(?ContextFilters $context, ?User $user): array
    {
        return null === $context ? [[], []] : $context->conditions($user?->getId());
    }

    public function findByCriteria(?int $players, ?int $maxTime, array $categories = [], array $mechanics = [], int $page = 1, int $limit = 50): array
    {
        $qb = $this->createQueryBuilder('g')
            ->where('g.isExpansion = false');

        if (null !== $players) {
            $qb->andWhere('g.minPlayers <= :players')
               ->andWhere('g.maxPlayers >= :players')
               ->setParameter('players', $players);
        }

        if (null !== $maxTime) {
            $qb->andWhere('(g.playingTime <= :maxTime OR g.playingTime = 0)')
               ->setParameter('maxTime', $maxTime);
        }

        return $qb
            ->orderBy('g.bggRank', 'ASC')
            ->addOrderBy('g.ratingBgg', 'DESC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Conditions d'un filtre `families=` / `verbs=` : une famille grand public lit `audience_families`, un verbe lit
     * `action_verbs` ; une clé inconnue est ignorée (jamais de filtre sur une donnée absente). Les fragments sont
     * constants, la valeur passe en paramètre. Rend la condition (OU entre clés) ou null, et complète `$params`.
     *
     * @param list<mixed> $keys
     * @param list<mixed> $params
     */
    private static function taxonomyCondition(array $keys, array &$params): ?string
    {
        $clauses = [];
        foreach ($keys as $key) {
            $key = \is_string($key) ? $key : null;
            if (AudienceFamilies::isKey($key)) {
                $clauses[] = 'g.audience_families::jsonb @> ?::jsonb';
            } elseif (ActionVerbs::isVerb($key)) {
                $clauses[] = 'g.action_verbs::jsonb @> ?::jsonb';
            } else {
                continue;
            }
            $params[] = json_encode([$key]);
        }

        return [] === $clauses ? null : '('.implode(' OR ', $clauses).')';
    }

    /**
     * Pool pour les recommandations : uniquement les jeux de la collection de l'utilisateur.
     * Les familles et verbes/joueurs/durée sont des filtres durs — le scoring gère le reste.
     *
     * @param string[] $familyKeys filtre sur familles grand public et verbes d'action si non vide
     */
    public function findUserCollectionForRecommendation(
        User $user,
        ?int $players,
        ?int $maxTime,
        array $familyKeys = [],
        array $categoryKeys = [],
        ?float $minComplexity = null,
        ?float $maxComplexity = null,
        ?ContextFilters $context = null,
    ): array {
        $conn = $this->getEntityManager()->getConnection();
        $conditions = ['ug.user_id = ?'];
        $params = [$user->getId()];

        if (!empty($familyKeys)) {
            $taxonomy = self::taxonomyCondition($familyKeys, $params);
            if (null !== $taxonomy) {
                $conditions[] = $taxonomy;
            }
        }

        if (!empty($categoryKeys)) {
            $jsonClauses = array_map(static fn ($c) => 'g.categories::jsonb @> ?::jsonb', $categoryKeys);
            $conditions[] = '('.implode(' OR ', $jsonClauses).')';
            foreach ($categoryKeys as $cat) {
                $params[] = json_encode([$cat]);
            }
        }

        if (null !== $players) {
            $conditions[] = 'g.min_players <= ? AND g.max_players >= ?';
            $params[] = $players;
            $params[] = $players;
        }

        if (null !== $maxTime) {
            $conditions[] = '(g.playing_time <= ? OR g.playing_time = 0)';
            $params[] = $maxTime;
        }

        if (null !== $minComplexity || null !== $maxComplexity) {
            // 0 = complexité inconnue : écartée dès qu'une difficulté est demandée
            $conditions[] = 'g.complexity > ?';
            $params[] = $minComplexity ?? 0;
            if (null !== $maxComplexity) {
                $conditions[] = 'g.complexity <= ?';
                $params[] = $maxComplexity;
            }
        }

        [$contextConditions, $contextParams] = $this->contextSql($context, $user);
        array_push($conditions, ...$contextConditions);
        array_push($params, ...$contextParams);

        $where = implode(' AND ', $conditions);

        $ids = $conn->fetchFirstColumn(
            "SELECT g.id FROM game g
             INNER JOIN user_game ug ON ug.game_id = g.id
             WHERE {$where}",
            $params
        );

        if (empty($ids)) {
            return [];
        }

        $games = $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($games as $game) {
            $indexed[$game->getId()] = $game;
        }

        return array_values(array_filter(
            array_map(static fn (int $id) => $indexed[$id] ?? null, array_map('intval', $ids))
        ));
    }

    /**
     * Jeux hors collection de l'utilisateur, filtrés par critères.
     * Triés par note BGG décroissante — scoring simple côté service.
     */
    /**
     * Jeux qui en réimplémentent un que le joueur possède (réédition, version collector) : `implements_bgg_ids` contient
     * le `bgg_id` d'un jeu de sa collection. Un seul balayage de `game`, au lieu d'une jointure par ligne candidate.
     *
     * @return list<int>
     */
    public function findReeditionIdsOfOwned(User $user): array
    {
        return array_map('intval', $this->getEntityManager()->getConnection()->fetchFirstColumn(
            // `??|` : l'opérateur jsonb « contient l'un des » (le point d'interrogation double échappe celui de PDO), qui
            // s'appuie sur l'index GIN `idx_game_implements_gin`.
            'SELECT g.id FROM game g
             WHERE g.implements_bgg_ids ??| ARRAY(SELECT g2.bgg_id::text FROM user_game ug JOIN game g2 ON g2.id = ug.game_id WHERE ug.user_id = ?)',
            [$user->getId()],
        ));
    }

    public function findDiscoverForRecommendation(
        User $user,
        ?int $players,
        ?int $maxTime,
        array $familyKeys = [],
        int $limit = 50,
        ?int $minYear = null,
        ?int $maxYear = null,
        array $categoryKeys = [],
        array $excludeIds = [],
        bool $baseGamesOnly = false,
        ?float $maxComplexity = null,
        ?int $minVotes = null,
        bool $library = false,
        ?float $minComplexity = null,
        ?ContextFilters $context = null,
        bool $collection = false,
        bool $expansionsOnly = false,
        bool $reeditionsExcluded = false,
    ): array {
        $conn = $this->getEntityManager()->getConnection();

        $conditions = [];
        $params = [];

        if ($collection) {
            // Ludothèque du joueur : on y joue ce qu'on a, sans seuil de note, de votes ni de mécaniques.
            $conditions[] = 'EXISTS (SELECT 1 FROM user_game ugc WHERE ugc.game_id = g.id AND ugc.user_id = ?)';
            $params[] = $user->getId();
            $minVotes = null;
        } elseif ($library) {
            // Ludothèque de l'association et des membres : on y joue, donc la collection du joueur n'est pas exclue.
            // Seule l'appartenance sort, jamais le propriétaire.
            $conditions[] = self::IN_LIBRARY;
            // Une ludothèque est petite : aucun seuil de note, de votes ni de mécaniques n'écarte un jeu qu'on peut sortir.
            // Un filtre de familles n'y est posé que si l'appelant en passe un (choix explicite du joueur).
            $minVotes = null;
        } else {
            $conditions[] = 'g.mechanics::text != \'[]\'';          // jeux enrichis uniquement
            $conditions[] = 'g.rating_bgg IS NOT NULL';
            $conditions[] = 'g.rating_bgg >= 6.5';
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM user_game ug WHERE ug.game_id = g.id AND ug.user_id = ?)';
            $params[] = $user->getId();
            // Rééditions et versions collector de jeux déjà en collection : en un seul calcul (`findReeditionIdsOfOwned`),
            // posé dans `excludeIds` par l'appelant qui enchaîne plusieurs requêtes (`reeditionsExcluded`), sinon calculé ici.
            if (!$reeditionsExcluded) {
                $excludeIds = array_values(array_unique([...$excludeIds, ...$this->findReeditionIdsOfOwned($user)]));
            }
        }

        if (!empty($familyKeys)) {
            $taxonomy = self::taxonomyCondition($familyKeys, $params);
            if (null !== $taxonomy) {
                $conditions[] = $taxonomy;
            }
        }

        if (null !== $players) {
            $conditions[] = 'g.min_players <= ? AND g.max_players >= ?';
            $params[] = $players;
            $params[] = $players;
        }

        if (null !== $maxTime) {
            $conditions[] = '(g.playing_time <= ? OR g.playing_time = 0)';
            $params[] = $maxTime;
        }

        if (null !== $minYear) {
            $conditions[] = 'g.year_published >= ?';
            $params[] = $minYear;
        }

        if (null !== $maxYear) {
            $conditions[] = 'g.year_published <= ?';
            $params[] = $maxYear;
        }

        if (!empty($categoryKeys)) {
            $jsonClauses = array_map(static fn ($c) => 'g.categories::jsonb @> ?::jsonb', $categoryKeys);
            $conditions[] = '('.implode(' OR ', $jsonClauses).')';
            foreach ($categoryKeys as $cat) {
                $params[] = json_encode([$cat]);
            }
        }

        if ($baseGamesOnly) {
            $conditions[] = 'g.is_expansion = false';
        } elseif ($expansionsOnly) {
            $conditions[] = 'g.is_expansion = true';
        }

        if (null !== $maxComplexity) {
            // 0 = complexité inconnue : on ne la présente pas comme « accessible »
            $conditions[] = 'g.complexity > 0 AND g.complexity <= ?';
            $params[] = $maxComplexity;
        }

        if (null !== $minComplexity) {
            $conditions[] = 'g.complexity > ?';
            $params[] = $minComplexity;
        }

        if (null !== $minVotes) {
            $conditions[] = 'g.users_rated >= ?';
            $params[] = $minVotes;
        }

        if (!empty($excludeIds)) {
            $placeholders = implode(',', array_fill(0, \count($excludeIds), '?'));
            $conditions[] = "g.id NOT IN ({$placeholders})";
            foreach ($excludeIds as $id) {
                $params[] = $id;
            }
        }

        [$contextConditions, $contextParams] = $this->contextSql($context, $user);
        array_push($conditions, ...$contextConditions);
        array_push($params, ...$contextParams);

        $where = implode(' AND ', $conditions);
        $params[] = $limit;

        $ids = $conn->fetchFirstColumn(
            "SELECT g.id FROM game g
             WHERE {$where}
             ORDER BY g.rating_bgg DESC NULLS LAST
             LIMIT ?",
            $params
        );

        if (empty($ids)) {
            return [];
        }

        $games = $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($games as $game) {
            $indexed[$game->getId()] = $game;
        }

        return array_values(array_filter(
            array_map(static fn (int $id) => $indexed[$id] ?? null, array_map('intval', $ids))
        ));
    }

    /**
     * Nouveautés : jeux de base parus entre `$fromYear` et `$toYear` (à paraître compris), absents de la collection
     * du joueur, du plus voté au moins voté.
     *
     * @return Game[]
     */
    public function findNewReleases(User $user, int $fromYear, int $toYear, int $limit, ?array $reeditionIds = null): array
    {
        // Rééditions de jeux possédés : calculées une fois par l'appelant qui enchaîne plusieurs requêtes (sinon ici).
        $reeditionIds ??= $this->findReeditionIdsOfOwned($user);
        $conditions = [
            'g.is_expansion = false',
            'g.year_published BETWEEN ? AND ?',
            'g.users_rated >= 20',
            '(g.rating_bgg IS NULL OR g.rating_bgg >= 6.0)',
            'NOT EXISTS (SELECT 1 FROM user_game ug WHERE ug.game_id = g.id AND ug.user_id = ?)',
        ];
        $params = [$fromYear, $toYear, $user->getId()];
        if ([] !== $reeditionIds) {
            $conditions[] = 'g.id NOT IN ('.implode(',', array_fill(0, \count($reeditionIds), '?')).')';
            array_push($params, ...$reeditionIds);
        }

        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT g.id FROM game g WHERE '.implode(' AND ', $conditions).' ORDER BY g.users_rated DESC, g.id LIMIT ?',
            [...$params, $limit]
        );
        if ([] === $ids) {
            return [];
        }

        $games = [];
        foreach ($this->createQueryBuilder('g')->where('g.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $game) {
            $games[$game->getId()] = $game;
        }

        return array_values(array_filter(array_map(static fn ($id) => $games[(int) $id] ?? null, $ids)));
    }

    /** Jeux de base de la ludothèque de l'association et des membres, sans doublon. */
    public function findLibraryGames(): array
    {
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT g.id FROM game g WHERE g.is_expansion = false AND '.self::IN_LIBRARY
        );
        if ([] === $ids) {
            return [];
        }

        return $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    public function findExistingBggIds(array $bggIds): array
    {
        if (empty($bggIds)) {
            return [];
        }

        $results = $this->createQueryBuilder('g')
            ->select('g.bggId')
            ->where('g.bggId IN (:ids)')
            ->setParameter('ids', $bggIds)
            ->getQuery()
            ->getArrayResult();

        return array_column($results, 'bggId');
    }

    /**
     * Recherche textuelle pleine — inclut les extensions et promos, pas de limite arbitraire.
     * Tri : d'abord les jeux de base (isExpansion=false) bien notés, puis les extensions.
     */
    public function searchByName(string $query, int $limit = 200): array
    {
        // Titre affiché (français si connu) et titre original, sans accents ni casse. f_unaccent() et les trois
        // expressions du WHERE sont celles des index trigramme (Version20270111100000) : les modifier ensemble.
        // Moins de 3 caractères : pas de trigramme, donc pas d'index. L'enveloppe f_unaccent() (appel SQL non
        // inlinable) coûterait alors ~70 % de plus qu'unaccent() sur le parcours complet : on garde unaccent().
        $ua = mb_strlen($query) < 3 ? 'unaccent' : 'f_unaccent';
        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            "SELECT id FROM game
             WHERE {$ua}(LOWER(name)) LIKE {$ua}(LOWER(:q))
                OR {$ua}(LOWER(COALESCE(name_original, ''))) LIKE {$ua}(LOWER(:q))
                OR {$ua}(LOWER(alt_names::text)) LIKE {$ua}(LOWER(:q))
             -- Le titre exact d'abord, puis ceux qui commencent par la saisie, puis le reste ;
             -- puis ceux qu'on ne trouve que par un nom alternatif ; à égalité, jeux de base avant extensions,
             -- puis note BGG décroissante
             ORDER BY ({$ua}(LOWER(name)) = {$ua}(LOWER(:exact)) OR {$ua}(LOWER(COALESCE(name_original, ''))) = {$ua}(LOWER(:exact))) DESC,
                      ({$ua}(LOWER(name)) LIKE {$ua}(LOWER(:prefix)) OR {$ua}(LOWER(COALESCE(name_original, ''))) LIKE {$ua}(LOWER(:prefix))) DESC,
                      ({$ua}(LOWER(name)) LIKE {$ua}(LOWER(:q)) OR {$ua}(LOWER(COALESCE(name_original, ''))) LIKE {$ua}(LOWER(:q))) DESC,
                      is_expansion ASC, rating_bgg DESC NULLS LAST
             LIMIT :limit",
            [
                'q' => '%'.addcslashes($query, '%_\\').'%',
                'exact' => $query,
                'prefix' => addcslashes($query, '%_\\').'%',
                'limit' => $limit,
            ],
        );
        if ([] === $ids) {
            return [];
        }

        $games = [];
        foreach ($this->findBy(['id' => $ids]) as $game) {
            $games[$game->getId()] = $game;
        }

        return array_values(array_filter(array_map(static fn ($id) => $games[$id] ?? null, $ids)));
    }

    public function findByBggIds(array $bggIds): array
    {
        if (empty($bggIds)) {
            return [];
        }

        return $this->createQueryBuilder('g')
            ->where('g.bggId IN (:ids)')
            ->setParameter('ids', $bggIds)
            ->getQuery()
            ->getResult();
    }

    /** « Déjà joué » : noté (note effective, F29), ou au moins une partie enregistrée (saisie ici ou importée de MyLudo). Alias `ug` requis. */
    private const USER_GAME_PLAYED = '(EXISTS (SELECT 1 FROM user_game_rating_effective ugr WHERE ugr.user_id = ug.user_id AND ugr.game_id = ug.game_id)
        OR EXISTS (SELECT 1 FROM game_session gs WHERE gs.user_id = ug.user_id AND gs.game_id = ug.game_id))';

    /**
     * @param bool|null $played true = déjà joués (notés sur BGG ou avec une partie), false = pas encore joués, null = tous
     */
    public function findByUserCollection(User $user, int $page = 1, int $limit = 50, ?bool $played = null, ?bool $isExpansion = null): array
    {
        $playedClause = match ($played) {
            true => 'AND '.self::USER_GAME_PLAYED,
            false => 'AND NOT '.self::USER_GAME_PLAYED,
            null => '',
        };

        $expansionClause = match ($isExpansion) {
            true => 'AND g.is_expansion = TRUE',
            false => 'AND g.is_expansion = FALSE',
            null => '',
        };

        // DBAL pour la pagination : le JOIN ManyToMany + setFirstResult de Doctrine ORM
        // génère une sous-requête qui casse le filtre. On récupère les IDs via SQL natif.
        // Joués → par note BGG utilisateur décroissante, puis note communauté
        // Pas encore joués → ordre alphabétique
        // Tous → rang BGG croissant
        $orderBy = match ($played) {
            true => '(SELECT ugr.rating FROM user_game_rating_effective ugr WHERE ugr.user_id = ug.user_id AND ugr.game_id = ug.game_id) DESC NULLS LAST, g.rating_bgg DESC NULLS LAST',
            false => 'g.name ASC',
            null => 'g.bgg_rank ASC NULLS LAST, g.rating_bgg DESC NULLS LAST',
        };

        $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            "SELECT ug.game_id
             FROM user_game ug
             JOIN game g ON g.id = ug.game_id
             WHERE ug.user_id = ? {$playedClause} {$expansionClause}
             ORDER BY {$orderBy}
             LIMIT ? OFFSET ?",
            [$user->getId(), $limit, ($page - 1) * $limit]
        );

        if (empty($ids)) {
            return [];
        }

        $games = $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        // Réordonne selon l'ordre de la requête DBAL
        $indexed = [];
        foreach ($games as $game) {
            $indexed[$game->getId()] = $game;
        }

        return array_values(array_filter(array_map(
            static fn (int $id) => $indexed[$id] ?? null,
            array_map('intval', $ids)
        )));
    }

    public function countUserCollection(User $user, ?bool $played = null, ?bool $isExpansion = null): int
    {
        $playedClause = match ($played) {
            true => 'AND '.self::USER_GAME_PLAYED,
            false => 'AND NOT '.self::USER_GAME_PLAYED,
            null => '',
        };

        $expansionClause = match ($isExpansion) {
            true => 'AND g.is_expansion = TRUE',
            false => 'AND g.is_expansion = FALSE',
            null => '',
        };

        $joinNeeded = null !== $isExpansion;
        if ($joinNeeded) {
            return (int) $this->getEntityManager()->getConnection()->fetchOne(
                "SELECT COUNT(*) FROM user_game ug JOIN game g ON g.id = ug.game_id WHERE ug.user_id = ? {$playedClause} {$expansionClause}",
                [$user->getId()]
            );
        }

        return (int) $this->getEntityManager()->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM user_game ug WHERE ug.user_id = ? {$playedClause}",
            [$user->getId()]
        );
    }

    /**
     * Jeux du CSV à enrichir pour la première fois. Les jeux déjà demandés à BGG
     * depuis moins de 7 jours (absents de la réponse, ou lot en erreur) sont
     * écartés ; ceux que des joueurs possèdent passent avant le reste du classement.
     *
     * @return string[] bggIds
     */
    public function findPendingEnrichmentIds(int $limit): array
    {
        $sql = "SELECT g.bgg_id FROM game g
                WHERE g.source = 'bgg_csv' AND g.bgg_id IS NOT NULL
                  AND (g.last_fetch_attempt_at IS NULL OR g.last_fetch_attempt_at < NOW() - INTERVAL '7 days')
                ORDER BY (EXISTS (SELECT 1 FROM user_game ug WHERE ug.game_id = g.id)
                          OR EXISTS (SELECT 1 FROM association_game ag WHERE ag.game_id = g.id)) DESC,
                         g.bgg_rank ASC NULLS LAST, g.rating_bgg DESC NULLS LAST";
        $params = [];

        if ($limit > 0) {
            $sql .= ' LIMIT ?';
            $params[] = $limit;
        }

        return $this->getEntityManager()->getConnection()->fetchFirstColumn($sql, $params);
    }

    /**
     * Jeux à resyncer (source = bgg_api) : seulement ceux dont la dernière synchro
     * est périmée — 30 jours pour un jeu classé, 90 pour les autres — les plus
     * anciens d'abord. Un jeu déjà demandé depuis moins de 7 jours est écarté.
     * Utilisé par la tâche cron de resync quotidien incrémental.
     *
     * @return string[] bggIds
     */
    public function findStaleForResync(int $limit): array
    {
        $sql = "
            SELECT bgg_id FROM game
            WHERE source = 'bgg_api'
              AND bgg_id IS NOT NULL
              AND (last_synced_at IS NULL
                   OR last_synced_at < NOW() - CASE WHEN bgg_rank IS NOT NULL THEN INTERVAL '30 days' ELSE INTERVAL '90 days' END)
              AND (last_fetch_attempt_at IS NULL OR last_fetch_attempt_at < NOW() - INTERVAL '7 days')
            ORDER BY last_synced_at ASC NULLS FIRST
        ";
        $params = [];

        if ($limit > 0) {
            $sql .= ' LIMIT ?';
            $params[] = $limit;
        }

        return $this->getEntityManager()->getConnection()->fetchFirstColumn($sql, $params);
    }

    /**
     * Date l'appel BGG de ces jeux, qu'il ait rapporté quelque chose ou non.
     *
     * @param string[] $bggIds
     */
    public function markFetchAttempted(array $bggIds): void
    {
        if ([] === $bggIds) {
            return;
        }

        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE game SET last_fetch_attempt_at = NOW() WHERE bgg_id IN (?)',
            [$bggIds],
            [ArrayParameterType::STRING],
        );
    }

    /**
     * Extensions citées par des jeux déjà enrichis mais absentes de la base.
     *
     * @return string[] bggIds
     */
    public function findMissingExpansionBggIds(int $limit): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT e.bgg_id
             FROM game g, jsonb_array_elements_text(g.expansion_bgg_ids::jsonb) AS e(bgg_id)
             WHERE NOT EXISTS (SELECT 1 FROM game x WHERE x.bgg_id = e.bgg_id)
             LIMIT ?',
            [$limit],
        );
    }

    /**
     * Vérifie si un bggId est déjà présent en base.
     */
    public function existsByBggId(string $bggId): bool
    {
        return (bool) $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM game WHERE bgg_id = ?',
            [$bggId]
        );
    }

    /**
     * Filtre par verbe(s) d'action (colonne JSON action_verbs) + critères optionnels.
     * Utilise DBAL pour le @> opérateur PostgreSQL sur jsonb.
     *
     * @param string[] $verbKeys ex: ['ouvriers', 'paquet']
     */
    public function findByVerbs(array $verbKeys, ?int $players, ?int $maxTime, int $page = 1, int $limit = 50, array $categories = [], array $taste = []): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $conditions = ['is_expansion = false'];
        $params = [];

        if (!empty($verbKeys)) {
            $jsonClauses = [];
            foreach ($verbKeys as $key) {
                $jsonClauses[] = 'action_verbs::jsonb @> ?::jsonb';
                $params[] = json_encode([$key]);
            }
            $conditions[] = '('.implode(' OR ', $jsonClauses).')';
        }

        // Un univers regroupe des catégories BGG : OU entre elles, ET avec les verbes.
        if (!empty($categories)) {
            $catClauses = [];
            foreach ($categories as $category) {
                $catClauses[] = 'categories::jsonb @> ?::jsonb';
                $params[] = json_encode([$category]);
            }
            $conditions[] = '('.implode(' OR ', $catClauses).')';
        }

        if (null !== $players) {
            $conditions[] = 'min_players <= ? AND max_players >= ?';
            $params[] = $players;
            $params[] = $players;
        }

        if (null !== $maxTime) {
            $conditions[] = '(playing_time <= ? OR playing_time = 0)';
            $params[] = $maxTime;
        }

        $where = implode(' AND ', $conditions);
        $offset = ($page - 1) * $limit;

        // Classement : jeux de l'asso d'abord, puis proximité avec les goûts du membre (verbes et familles de son profil
        // que le jeu porte), puis rang BGG. Sans profil, le terme de goûts vaut 0 pour tous.
        $affinity = '0::int';
        if ([] !== $taste) {
            $parts = [];
            foreach ($taste as $key) {
                $parts[] = '(CASE WHEN (action_verbs::jsonb || audience_families::jsonb) @> ?::jsonb THEN 1 ELSE 0 END)';
                $params[] = json_encode([(string) $key]);
            }
            $affinity = implode(' + ', $parts);
        }
        $params[] = $limit;
        $params[] = $offset;

        $ids = $conn->fetchFirstColumn(
            "SELECT id FROM game WHERE {$where}
             ORDER BY EXISTS (SELECT 1 FROM association_game ag WHERE ag.game_id = game.id) DESC,
                      ({$affinity}) DESC,
                      bgg_rank ASC NULLS LAST, rating_bgg DESC NULLS LAST
             LIMIT ? OFFSET ?",
            $params
        );

        if (empty($ids)) {
            return [];
        }

        // Recharge les entités en préservant l'ordre DBAL
        $games = $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($games as $game) {
            $indexed[$game->getId()] = $game;
        }

        return array_values(array_filter(
            array_map(static fn (int $id) => $indexed[$id] ?? null, array_map('intval', $ids))
        ));
    }

    /**
     * Présélectionne les candidats similaires à un jeu de référence : tout jeu qui partage au moins un verbe d'action,
     * une mécanique ou une catégorie, classé par recouvrement pondéré (verbes 3, mécaniques 2, catégories 1) puis par
     * note. Le classement final est fait par `RecommendationService::computeSimilarity` ; ici on ne coupe que sur le
     * recouvrement, pour qu'un jeu très proche mais peu populaire ne soit pas écarté par 120 classiques.
     *
     * @return Game[]
     */
    public function findSimilarCandidates(Game $ref, int $limit = 30): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $conditions = [
            'g.id != '.(int) $ref->getId(),
            'g.is_expansion = false',
            'g.rating_bgg IS NOT NULL',
            'g.rating_bgg >= 5.5',
            // Une fiche à dix votes affiche volontiers 10/10 : on ne propose pas un jeu qu'à peine quelqu'un a noté.
            'g.users_rated >= 300',
            'g.mechanics::text != \'[]\'',
        ];

        // [colonne, poids, valeurs du jeu de référence]
        $axes = [
            ['action_verbs', 3, $ref->getActionVerbs()],
            ['mechanics', 2, $ref->getMechanics()],
            ['categories', 1, $ref->getCategories()],
        ];
        $terms = [];
        $params = [];
        foreach ($axes as [$column, $weight, $values]) {
            if ([] === $values) {
                continue;
            }
            $in = implode(',', array_fill(0, \count($values), '?'));
            $terms[] = "{$weight} * (SELECT COUNT(*) FROM jsonb_array_elements_text(g.{$column}::jsonb) v WHERE v IN ({$in}))";
            array_push($params, ...array_values($values));
        }
        if ([] === $terms) {
            // Aucun trait connu : retour à la note, comme avant.
            $overlap = '0::int';
        } else {
            $overlap = implode(' + ', $terms);
            $conditions[] = "({$overlap}) > 0";
            // Les paramètres servent deux fois (condition, tri) : on les répète dans le même ordre.
            $params = [...$params, ...$params];
        }

        $where = implode(' AND ', $conditions);
        // `0::int` et non `0` : un entier nu dans ORDER BY désigne une colonne par sa position (erreur 42P10).
        $ids = $conn->fetchFirstColumn(
            "SELECT g.id FROM game g WHERE {$where} ORDER BY ({$overlap}) DESC, g.rating_bgg DESC NULLS LAST LIMIT ?",
            [...$params, $limit]
        );

        if (empty($ids)) {
            return [];
        }

        return $this->createQueryBuilder('g')
            ->where('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    public function findNotPlayedRecently(int $daysThreshold = 180, int $limit = 10): array
    {
        $threshold = new \DateTimeImmutable("-{$daysThreshold} days");

        return $this->createQueryBuilder('g')
            ->leftJoin('App\Entity\GameSession', 's', 'WITH', 's.game = g')
            ->where('s.id IS NULL OR s.playedAt < :threshold')
            ->andWhere('g.ratingBgg >= 7.0')
            ->setParameter('threshold', $threshold)
            ->orderBy('g.ratingBgg', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
