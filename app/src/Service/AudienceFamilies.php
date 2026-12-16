<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Les huit familles grand public (F01, docs/specifications/taxonomie-correspondance.md §1), calculées côté serveur
 * à partir des données en base. Une donnée absente (0, null, liste vide) ne déclenche pas la règle et n'écarte aucun jeu.
 */
final class AudienceFamilies
{
    /** Clé => libellé, dans l'ordre fixe de priorité : on garde les trois premières familles portées. */
    public const LABELS = [
        'enfants' => 'Enfants',
        'cooperatif' => 'Coopératif',
        'duo' => 'Duo',
        'enquete' => 'Enquête',
        'ambiance' => 'Ambiance',
        'rapide' => 'Rapide',
        'familial' => 'Familial',
        'strategie' => 'Stratégie',
    ];

    public const MAX = 3;

    private const ENQUETE_CATEGORIES = ['Murder / Mystery', 'Deduction'];
    private const AMBIANCE_CATEGORIES = ['Party Game', 'Humor', 'Trivia', 'Word Game', 'Bluffing', 'Action / Dexterity'];
    private const AMBIANCE_MECHANICS = ['Mime', 'Singing', 'Communication Limits'];
    private const STRATEGIE_CATEGORIES = ['Wargame', 'Abstract Strategy'];
    private const STRATEGIE_VERBS = ['ouvriers', 'paquet', 'moteur', 'territoires'];

    public static function isKey(?string $key): bool
    {
        return null !== $key && isset(self::LABELS[$key]);
    }

    /**
     * @param string[]   $categories
     * @param string[]   $mechanics
     * @param string[]   $verbs       verbes d'action du jeu (F04)
     * @param int[]|null $bestPlayers sondage « idéal », null = inconnu
     *
     * @return string[] clés, trois au plus, dans l'ordre de LABELS
     */
    public static function compute(
        array $categories,
        array $mechanics,
        array $verbs,
        ?int $minAge,
        int $maxPlayers,
        ?array $bestPlayers,
        int $playingTime,
        float $complexity,
    ): array {
        $has = static fn (array $haystack, array $wanted): bool => [] !== array_intersect($haystack, $wanted);
        $ageKnown = null !== $minAge && $minAge > 0;

        $enfants = \in_array('Children\'s Game', $categories, true) || ($ageKnown && $minAge <= 6);

        $found = [
            'enfants' => $enfants,
            'cooperatif' => \in_array('Cooperative Game', $mechanics, true),
            'duo' => 2 === $maxPlayers || (null !== $bestPlayers && [2] === array_map('intval', $bestPlayers)),
            'enquete' => $has($categories, self::ENQUETE_CATEGORIES) || \in_array('Targeted Clues', $mechanics, true),
            'ambiance' => $has($categories, self::AMBIANCE_CATEGORIES) || $has($mechanics, self::AMBIANCE_MECHANICS),
            'rapide' => $playingTime >= 1 && $playingTime <= 30,
            'familial' => $complexity >= 1.0 && $complexity <= 2.5 && !$enfants
                && (!$ageKnown || $minAge <= 12) && $playingTime <= 90,
            'strategie' => $complexity >= 3.0 || $has($categories, self::STRATEGIE_CATEGORIES) || $has($verbs, self::STRATEGIE_VERBS),
        ];

        return \array_slice(array_keys(array_filter($found)), 0, self::MAX);
    }
}
