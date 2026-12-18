<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * Filtres de contexte (« qu'est-ce qu'on joue maintenant, avec ces gens et ce temps ? ») de « À quoi on joue »
 * (recommandations). Tout vient du catalogue déjà importé : aucun appel à BGG.
 *
 * Un jeu sans donnée (poids, durée, âge, mécaniques, sondage de joueurs) n'est jamais écarté : il reste visible et le front
 * l'étiquette « inconnu ». Les conditions sont du SQL natif sur la table `game` aliasée.
 */
final readonly class ContextFilters
{
    /** Ajustement au nombre de joueurs : `best` = idéal (sondage BGG), `recommended` = conseillé ; absent = simplement jouable. */
    public const FITS = ['best', 'recommended'];

    /** Mécaniques BGG d'un jeu coopératif (« Cooperative Game » sur BGG, « Cooperative » dans les données de départ). */
    private const COOP_MECHANICS = ['Cooperative Game', 'Cooperative'];

    public function __construct(
        public ?int $players = null,
        public ?int $maxTime = null,
        public ?string $fit = null,
        public ?string $weight = null,
        public ?bool $coop = null,
        public ?int $age = null,
        public ?bool $played = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $fit = $request->query->getString('fit');
        $weight = $request->query->getString('weight');
        $flag = static fn (string $key): ?bool => $request->query->has($key) && '' !== $request->query->getString($key)
            ? $request->query->getBoolean($key)
            : null;

        return new self(
            players: $request->query->getInt('players') ?: null,
            maxTime: $request->query->getInt('maxTime') ?: null,
            fit: \in_array($fit, self::FITS, true) ? $fit : null,
            weight: isset(RecommendationService::DIFFICULTY_BANDS[$weight]) ? $weight : null,
            coop: $flag('coop'),
            age: $request->query->getInt('age') ?: null,
            played: $flag('played'),
        );
    }

    /**
     * Même réglage depuis un corps JSON (recommandation de groupe, en `POST`) ; une valeur invalide est ignorée.
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?int $players, ?int $maxTime): self
    {
        $flag = static fn (string $key): ?bool => isset($data[$key]) && \is_bool($data[$key]) ? $data[$key] : null;
        $age = $data['age'] ?? null;

        return new self(
            players: $players,
            maxTime: $maxTime,
            fit: isset($data['fit']) && \in_array($data['fit'], self::FITS, true) ? $data['fit'] : null,
            weight: isset($data['weight']) && \is_string($data['weight']) && isset(RecommendationService::DIFFICULTY_BANDS[$data['weight']]) ? $data['weight'] : null,
            coop: $flag('coop'),
            age: \is_int($age) && $age >= 1 && $age <= 99 ? $age : null,
            played: $flag('played'),
        );
    }

    /**
     * Joueurs (jouable) et durée ne sont pas ici : les recommandations les posent déjà.
     *
     * @return array{0: string[], 1: array<int, mixed>} conditions SQL (alias `g`, paramètres `?`) et leurs valeurs, dans l'ordre
     */
    public function conditions(?int $userId): array
    {
        $conditions = [];
        $params = [];

        if (null !== $this->fit && null !== $this->players) {
            $column = 'best' === $this->fit ? 'g.best_players' : 'g.recommended_players';
            $conditions[] = "({$column} IS NULL OR {$column}::jsonb @> ?::jsonb)";
            $params[] = json_encode([$this->players]);
        }

        if (null !== $this->weight) {
            [$min, $max] = RecommendationService::DIFFICULTY_BANDS[$this->weight];
            $range = ['g.complexity > ?'];
            $params[] = $min ?? 0;
            if (null !== $max) {
                $range[] = 'g.complexity <= ?';
                $params[] = $max;
            }
            // 0 = poids inconnu : le jeu reste visible
            $conditions[] = '(g.complexity = 0 OR ('.implode(' AND ', $range).'))';
        }

        if (null !== $this->coop) {
            $coop = '('.implode(' OR ', array_fill(0, \count(self::COOP_MECHANICS), 'g.mechanics::jsonb @> ?::jsonb')).')';
            // pas de mécaniques = fiche pas encore enrichie : coopératif ou non, on ne sait pas
            $conditions[] = "(g.mechanics::text = '[]' OR ".($this->coop ? $coop : "NOT {$coop}").')';
            foreach (self::COOP_MECHANICS as $mechanic) {
                $params[] = json_encode([$mechanic]);
            }
        }

        if (null !== $this->age) {
            $conditions[] = '(g.min_age IS NULL OR g.min_age <= ?)';
            $params[] = $this->age;
        }

        if (null !== $this->played && null !== $userId) {
            // Joué = noté (note effective), une partie enregistrée, ou un vote « j'ai joué » (« et j'aime » ou « bof »).
            $played = "(EXISTS (SELECT 1 FROM user_game_rating_effective ugp WHERE ugp.user_id = ? AND ugp.game_id = g.id)
                OR EXISTS (SELECT 1 FROM game_session gsp WHERE gsp.user_id = ? AND gsp.game_id = g.id)
                OR EXISTS (SELECT 1 FROM game_feedback gfp WHERE gfp.user_id = ? AND gfp.game_id = g.id AND gfp.verdict IN ('played_liked', 'played_meh')))";
            $conditions[] = $this->played ? $played : "NOT {$played}";
            array_push($params, $userId, $userId, $userId);
        }

        return [$conditions, $params];
    }
}
