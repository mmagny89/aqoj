<?php

declare(strict_types=1);

namespace App\Barcode;

/** Code-barres d'une boîte, ramené à une forme unique : EAN-13 ou EAN-8 à clé exacte. */
final class Barcode
{
    /** Nombre de codes retenus pour une même boîte. */
    public const MAX_PER_ITEM = 10;

    /** Un UPC-A (12 chiffres) est complété d'un zéro en tête ; tout autre contenu rend null. */
    public static function normalize(string $raw): ?string
    {
        $code = trim($raw);
        if (1 !== preg_match('/^(?:\d{8}|\d{12}|\d{13})$/D', $code)) {
            return null;
        }
        if (12 === \strlen($code)) {
            $code = '0'.$code;
        }

        // Clé GTIN : depuis la droite, hors clé, les chiffres pèsent alternativement 3 et 1.
        $sum = 0;
        foreach (str_split(strrev(substr($code, 0, -1))) as $position => $digit) {
            $sum += (int) $digit * (0 === $position % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($code, -1) ? $code : null;
    }

    /**
     * @param array<mixed> $raw
     *
     * @return list<string> les codes valides, sans doublon
     */
    public static function normalizeAll(array $raw): array
    {
        $codes = [];
        foreach ($raw as $value) {
            $code = \is_string($value) ? self::normalize($value) : null;
            if (null !== $code) {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }
}
