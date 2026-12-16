<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Barcode\Barcode;
use App\MyLudo\CsvParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BarcodeTest extends TestCase
{
    /** F25-S03 */
    #[DataProvider('codes')]
    public function testNormaliseOuIgnore(string $saisi, ?string $attendu): void
    {
        self::assertSame($attendu, Barcode::normalize($saisi));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function codes(): iterable
    {
        yield 'EAN-13' => ['3760267990656', '3760267990656'];
        yield 'EAN-8' => ['96385074', '96385074'];
        yield 'UPC-A complété' => ['036000291452', '0036000291452'];
        yield 'espaces autour' => [' 3770000010510 ', '3770000010510'];
        yield 'clé fausse' => ['3760267990657', null];
        yield 'vide' => ['', null];
        yield 'texte' => ['abc', null];
        yield 'tirets' => ['376-026799065-6', null];
        yield 'longueur inconnue' => ['1234567', null];
        yield 'retour à la ligne' => ["96385074\n96385074", null];
    }

    /** F25-S03 : plusieurs codes par cellule, cellule vide ou illisible, sans bloquer la ligne. */
    public function testLeParseurLitLaColonneEan(): void
    {
        $rows = (new CsvParser())->parse(
            "ID;Titre;Sous-titre;Édition;Type;EAN;Note personnelle\n"
            ."1;Deux codes;;2020;basegame;3760267990656,3770000010510;7\n"
            ."2;Vide;;2020;basegame;;0\n"
            ."3;Illisible;;2020;basegame;n/a,3760267990657;0\n"
            ."4;Répété;;2020;basegame;036000291452,0036000291452;0\n"
        );

        self::assertSame([['3760267990656', '3770000010510'], [], [], ['0036000291452']], array_column($rows, 'codes'));
        self::assertSame(7.0, $rows[0]['rating']);
    }

    /** F25-S04 */
    public function testSansColonneEanLesLignesNOntPasDeCode(): void
    {
        $rows = (new CsvParser())->parse("ID;Titre;Édition;Type\n5;Lama;2019;basegame\n");

        self::assertSame([], $rows[0]['codes']);
    }
}
