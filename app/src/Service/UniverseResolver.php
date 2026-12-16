<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\ThemeMappingRepository;

/** Traduit les catégories BGG d'un jeu en univers, et les univers en catégories (filtre). */
final class UniverseResolver
{
    public function __construct(private readonly ThemeMappingRepository $mappings)
    {
    }

    /**
     * Univers d'un jeu, dédoublonnés, dans l'ordre d'affichage. Une catégorie sans ligne ou masquée est ignorée.
     *
     * @param list<string> $categories
     *
     * @return list<array{key: string, label: string, emoji: string}>
     */
    public function forCategories(array $categories): array
    {
        $groupOf = $this->mappings->groupsByCategory();
        $found = [];
        foreach ($categories as $category) {
            $group = $groupOf[$category] ?? null;
            if (null !== $group && isset(Universes::ALL[$group])) {
                $found[$group] = true;
            }
        }

        $universes = [];
        foreach (Universes::ALL as $key => $meta) {
            if (isset($found[$key])) {
                $universes[] = ['key' => $key] + $meta;
            }
        }

        return $universes;
    }

    /**
     * Les dix univers avec leurs catégories BGG (les masquées n'y figurent pas).
     *
     * @return list<array{key: string, label: string, emoji: string, bggCategories: list<string>}>
     */
    public function catalogue(): array
    {
        $byGroup = [];
        foreach ($this->mappings->groupsByCategory() as $category => $group) {
            $byGroup[$group][] = (string) $category;
        }

        $catalogue = [];
        foreach (Universes::ALL as $key => $meta) {
            $categories = $byGroup[$key] ?? [];
            sort($categories);
            $catalogue[] = ['key' => $key] + $meta + ['bggCategories' => $categories];
        }

        return $catalogue;
    }
}
