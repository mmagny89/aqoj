<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\GameRepository;

/**
 * Outil du recalage des poids de similarité (F06) : photographie les cinq premiers voisins de jeux de référence,
 * puis compare deux photographies (avant / après un changement de poids). Ne touche à aucun poids.
 */
class NeighbourSnapshot
{
    public function __construct(
        private readonly GameRepository $games,
        private readonly RecommendationService $recommendations,
    ) {
    }

    /**
     * @param list<string> $bggIds jeux de référence
     *
     * @return array<string, array{name: string, neighbours: list<array{bggId: string, name: string, similarity: int}>}|null>
     *                                                                                                                        null = jeu de référence introuvable
     */
    public function take(array $bggIds, int $count = 5): array
    {
        $snapshot = [];
        foreach ($bggIds as $bggId) {
            $game = $this->games->findOneBy(['bggId' => $bggId]);
            if (null === $game) {
                $snapshot[$bggId] = null;
                continue;
            }
            $snapshot[$bggId] = [
                'name' => $game->getName(),
                'neighbours' => array_map(
                    static fn (array $row): array => [
                        'bggId' => (string) $row['game']->getBggId(),
                        'name' => $row['game']->getName(),
                        'similarity' => $row['similarity'],
                    ],
                    $this->recommendations->findSimilar($game, $count),
                ),
            ];
        }

        return $snapshot;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<string, array{name: string, kept: int, entered: list<string>, left: list<string>, orderChanged: bool}>
     */
    public static function compare(array $before, array $after): array
    {
        $report = [];
        foreach ($before as $bggId => $old) {
            $new = $after[$bggId] ?? null;
            if (!\is_array($old) || !\is_array($new)) {
                continue;
            }
            $oldIds = array_column($old['neighbours'], 'bggId');
            $newIds = array_column($new['neighbours'], 'bggId');
            $names = array_column([...$old['neighbours'], ...$new['neighbours']], 'name', 'bggId');
            $kept = array_values(array_intersect($oldIds, $newIds));

            $report[(string) $bggId] = [
                'name' => (string) $new['name'],
                'kept' => \count($kept),
                'entered' => array_map(static fn (string $id): string => $names[$id], array_values(array_diff($newIds, $oldIds))),
                'left' => array_map(static fn (string $id): string => $names[$id], array_values(array_diff($oldIds, $newIds))),
                'orderChanged' => array_values(array_intersect($oldIds, $newIds)) !== array_values(array_intersect($newIds, $oldIds)),
            ];
        }

        return $report;
    }
}
