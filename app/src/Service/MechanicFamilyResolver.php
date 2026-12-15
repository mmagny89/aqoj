<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Repository\MechanicMappingRepository;

/**
 * Classe les mécaniques BGG d'un jeu en verbes d'action et en attributs (F04).
 * Le nom de la classe est conservé : le renommage suivra avec la bascule des données de `game` (F05).
 */
class MechanicFamilyResolver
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
     * - families, detectedEngines : alias transitoires (verbes ; verbes structurants) lus par les colonnes de `game`
     *   jusqu'à F05.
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

    public function resolveForGame(Game $game): array
    {
        return $this->resolve($game->getMechanics());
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
