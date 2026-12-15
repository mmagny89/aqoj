<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Repository\MechanicMappingRepository;

/**
 * Classe les mécaniques BGG d'un jeu en verbes d'action et en attributs (F04).
 * Résolveur de verbes (F05) : sert aussi à poser les familles grand public (F01), qui lisent les verbes.
 */
class ActionVerbResolver
{
    /** @var array<string, array{action: ?string, attribute: ?string}>|null */
    private ?array $mappings = null;

    public function __construct(private readonly MechanicMappingRepository $repository)
    {
    }

    /**
     * - verbs      : verbes du jeu, du plus au moins représenté ; à égalité, les structurants d'abord
     * - solo, campagne : attributs du jeu
     * - unknown    : mécaniques absentes de la table (« à classer »), qui n'écartent rien
     * - families, detectedEngines : alias transitoires (verbes ; verbes structurants) qui alimentent les anciennes
     *   colonnes de `game` jusqu'à F06, qui les supprime.
     *
     * @param string[] $bggMechanics
     *
     * @return array{verbs: string[], solo: bool, campagne: bool, unknown: string[], families: string[], detectedEngines: string[]}
     */
    public function resolve(array $bggMechanics): array
    {
        $mappings = $this->getMappings();

        $counts = [];
        $attributes = [];
        $unknown = [];

        foreach ($bggMechanics as $mechanic) {
            if (!isset($mappings[$mechanic])) {
                $unknown[$mechanic] = true;
                continue;
            }
            ['action' => $action, 'attribute' => $attribute] = $mappings[$mechanic];
            if (null !== $action) {
                $counts[$action] = ($counts[$action] ?? 0) + 1;
            }
            if (null !== $attribute) {
                $attributes[$attribute] = true;
            }
        }

        // Tri stable : nombre de mécaniques décroissant, structurants d'abord à égalité, puis ordre de la liste.
        $order = array_flip(array_keys(ActionVerbs::LABELS));
        $verbs = array_keys($counts);
        usort($verbs, static function (string $a, string $b) use ($counts, $order): int {
            if ($counts[$a] !== $counts[$b]) {
                return $counts[$b] <=> $counts[$a];
            }
            $structurantA = ActionVerbs::isStructurant($a);
            $structurantB = ActionVerbs::isStructurant($b);
            if ($structurantA !== $structurantB) {
                return $structurantB <=> $structurantA;
            }

            return $order[$a] <=> $order[$b];
        });

        return [
            'verbs' => $verbs,
            'solo' => isset($attributes['solo']),
            'campagne' => isset($attributes['campagne']),
            'unknown' => array_keys($unknown),
            'families' => $verbs,
            'detectedEngines' => array_values(array_filter($verbs, ActionVerbs::isStructurant(...))),
        ];
    }

    /**
     * Verbes, attributs et familles grand public d'un jeu, d'après ses seules données en base (aucun appel BGG).
     * Mécaniques ou catégories absentes = listes vides, jamais d'exception.
     *
     * @param string[]|null $categories
     * @param string[]|null $mechanics
     * @param int[]|null    $bestPlayers
     *
     * @return array{verbs: string[], solo: bool, campagne: bool, unknown: string[], families: string[], detectedEngines: string[], audience: string[]}
     */
    public function classify(
        ?array $categories,
        ?array $mechanics,
        ?int $minAge,
        int $maxPlayers,
        ?array $bestPlayers,
        int $playingTime,
        float $complexity,
    ): array {
        $categories ??= [];
        $resolved = $this->resolve($mechanics ?? []);
        $resolved['audience'] = AudienceFamilies::compute(
            $categories,
            $mechanics ?? [],
            $resolved['verbs'],
            $minAge,
            $maxPlayers,
            $bestPlayers,
            $playingTime,
            $complexity,
        );

        return $resolved;
    }

    /** @return array{verbs: string[], solo: bool, campagne: bool, unknown: string[], families: string[], detectedEngines: string[], audience: string[]} */
    public function classifyGame(Game $game): array
    {
        return $this->classify(
            $game->getCategories(),
            $game->getMechanics(),
            $game->getMinAge(),
            $game->getMaxPlayers(),
            $game->getBestPlayers(),
            $game->getPlayingTime(),
            $game->getComplexity(),
        );
    }

    /** @return array<string, array{action: ?string, attribute: ?string}> mécanique BGG => verbe / attribut */
    public function getMappings(): array
    {
        return $this->mappings ??= $this->repository->getMappings();
    }

    /** @return array<string, string> mécanique BGG => verbe, pour les seules mécaniques qui en ont un */
    public function getFamilyMap(): array
    {
        $map = [];
        foreach ($this->getMappings() as $mechanic => $row) {
            if (null !== $row['action']) {
                $map[$mechanic] = $row['action'];
            }
        }

        return $map;
    }

    public function invalidateCache(): void
    {
        $this->mappings = null;
    }
}
