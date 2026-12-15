<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Les 13 verbes d'action qui classent les mécaniques BGG (docs/specifications/taxonomie-correspondance.md §4).
 * Liste fermée en code : le libellé en langage courant vit ici, à un seul endroit, et l'API l'expose.
 */
final class ActionVerbs
{
    /** Clé => libellé courant. Les six premiers sont les verbes structurants. */
    public const LABELS = [
        'ouvriers' => 'placer ses ouvriers',
        'paquet' => 'construire son paquet',
        'moteur' => 'construire un moteur',
        'territoires' => 'se disputer des territoires',
        'cartes' => 'jouer ses cartes',
        'encheres' => 'enchérir et négocier',
        'tuiles' => 'poser des tuiles',
        'deplacement' => 'déplacer ses pions',
        'ressources' => 'gérer ses ressources',
        'chance' => 'lancer les dés et tenter sa chance',
        'bluff' => 'bluffer et déduire',
        'equipe' => 'jouer ensemble',
        'adresse' => 'adresse, mémoire et rapidité',
    ];

    /** Verbes structurants : poids 3 dans la similarité, premiers à égalité. */
    public const STRUCTURANTS = ['ouvriers', 'paquet', 'moteur', 'territoires', 'cartes', 'encheres'];

    /** Attributs du jeu (ni verbe ni famille). */
    public const ATTRIBUTES = [
        'solo' => 'jouable en solo',
        'campagne' => 'campagne ou scénarios',
    ];

    public static function isVerb(?string $key): bool
    {
        return null !== $key && \array_key_exists($key, self::LABELS);
    }

    public static function isAttribute(?string $key): bool
    {
        return null !== $key && \array_key_exists($key, self::ATTRIBUTES);
    }

    public static function isStructurant(string $verb): bool
    {
        return \in_array($verb, self::STRUCTURANTS, true);
    }

    /**
     * Les deux premiers verbes d'un jeu, en libellés courants (résumé de la fiche).
     * Les verbes inconnus sont ignorés.
     *
     * @param list<string> $verbs verbes déjà triés
     *
     * @return list<string>
     */
    public static function summary(array $verbs, int $max = 2): array
    {
        $labels = [];
        foreach ($verbs as $verb) {
            if (isset(self::LABELS[$verb])) {
                $labels[] = self::LABELS[$verb];
            }
            if (\count($labels) >= $max) {
                break;
            }
        }

        return $labels;
    }
}
