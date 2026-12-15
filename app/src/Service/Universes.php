<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Les dix univers qui regroupent les catégories BGG (docs/specifications/taxonomie-correspondance.md §2).
 * Liste fermée en code : `theme_mapping.theme_group` ne vaut qu'une de ces clés ou `hidden`.
 * Le libellé et l'emoji (décoratif, à masquer aux lecteurs d'écran) vivent ici, à un seul endroit.
 */
final class Universes
{
    /** Valeur de `theme_group` pour une catégorie qui n'est rattachée à aucun univers. */
    public const HIDDEN = 'hidden';

    /** Clé => libellé et emoji, dans l'ordre d'affichage. */
    public const ALL = [
        'fantastique' => ['label' => 'Fantastique', 'emoji' => '🧙'],
        'sf' => ['label' => 'SF', 'emoji' => '🚀'],
        'histoire' => ['label' => 'Histoire', 'emoji' => '🏛️'],
        'nature' => ['label' => 'Nature et animaux', 'emoji' => '🌿'],
        'horreur' => ['label' => 'Horreur', 'emoji' => '👻'],
        'crime' => ['label' => 'Crime et espionnage', 'emoji' => '🕵️'],
        'aventure' => ['label' => 'Aventure et pirates', 'emoji' => '🗺️'],
        'ville' => ['label' => 'Ville et commerce', 'emoji' => '🏙️'],
        'pop' => ['label' => 'Pop culture', 'emoji' => '🎬'],
        'abstrait' => ['label' => 'Abstrait', 'emoji' => '🧩'],
    ];

    public const HIDDEN_LABEL = 'Masqué';

    /** Une clé acceptée par l'administration : un univers ou `hidden`. */
    public static function isGroup(mixed $key): bool
    {
        return \is_string($key) && (self::HIDDEN === $key || isset(self::ALL[$key]));
    }

    /** @return array{label: string, emoji: string} */
    public static function describe(string $key): array
    {
        return self::ALL[$key] ?? ['label' => self::HIDDEN_LABEL, 'emoji' => ''];
    }
}
