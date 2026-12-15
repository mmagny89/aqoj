<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Video\TitleNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TitleNormalizerTest extends TestCase
{
    // F16-S03 : le préfixe « Ludochrono - » est retiré
    public function testLePrefixeLudochronoEstRetire(): void
    {
        self::assertSame('azul', TitleNormalizer::forVideo('Ludochrono - Azul'));
        self::assertSame('azul', TitleNormalizer::forVideo('LUDOCHRONO – Azul'));
        self::assertSame('azul', TitleNormalizer::forVideo('  ludochrono-Azul '));
    }

    // F16-S04 : accents, casse et ponctuation ne changent pas le candidat
    /** @return iterable<string, array{string, string}> */
    public static function variantes(): iterable
    {
        yield 'accents' => ['Ludochrono - Les Aventuriers du Rail Éléphant', 'les aventuriers du rail elephant'];
        yield 'casse' => ['LUDOCHRONO - SKULL KING', 'skull king'];
        yield 'ponctuation' => ["Ludochrono - L'Île interdite !", 'l ile interdite'];
        yield 'ligature' => ['Ludochrono - Cœur de Dragon', 'coeur de dragon'];
        yield 'espaces' => ['Ludochrono -   7   Wonders  ', '7 wonders'];
    }

    #[DataProvider('variantes')]
    public function testLesVariantesDeGraphieDonnentLaMemeCle(string $titre, string $attendu): void
    {
        self::assertSame($attendu, TitleNormalizer::forVideo($titre));
        // Le nom du jeu, écrit autrement, aboutit à la même clé.
        self::assertSame($attendu, TitleNormalizer::normalize(mb_strtoupper($attendu)));
    }

    public function testUnTitreSansPrefixeResteComparable(): void
    {
        self::assertSame('azul', TitleNormalizer::forVideo('Azul'));
        self::assertSame('ludochrono azul', TitleNormalizer::forVideo('Ludochrono Azul'));
    }
}
