<?php

declare(strict_types=1);

namespace App\Video;

/** Normalisation des titres pour le rapprochement vidéo ↔ jeu : sans préfixe, accents, casse ni ponctuation. */
final class TitleNormalizer
{
    /** Préfixe de la chaîne : « Ludochrono - », avec tiret court ou long, deux-points ou barre. */
    private const PREFIX = '/^\s*ludochrono\s*[-–—:|]\s*/iu';

    public static function stripPrefix(string $title): string
    {
        return preg_replace(self::PREFIX, '', $title) ?? $title;
    }

    public static function normalize(string $text): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
        $ascii = false === $ascii ? mb_strtolower($text) : $ascii;

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');
    }

    /** Titre d'une vidéo, prêt à comparer au nom normalisé d'un jeu. */
    public static function forVideo(string $title): string
    {
        return self::normalize(self::stripPrefix($title));
    }
}
