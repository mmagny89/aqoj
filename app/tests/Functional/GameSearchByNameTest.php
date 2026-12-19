<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Repository\GameRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Recherche textuelle du catalogue : sans accents ni casse, sur le titre, l'original et les noms alternatifs. */
final class GameSearchByNameTest extends KernelTestCase
{
    public function testAccentsEtCasseSontIgnores(): void
    {
        $this->jeu('Zzsearch Pandémie Légacy');

        self::assertCount(1, $this->chercher('zzsearch PANDEMIE legacy'));
        self::assertCount(1, $this->chercher('ZZSEARCH pandémie'));
    }

    public function testLeTitreOriginalEtUnNomAlternatifTrouventLeJeu(): void
    {
        $id = $this->jeu('Zzsearch Titre Français', 'Zzsearch Original Title', ['Zzsearch Überspiel']);

        self::assertSame([$id], $this->chercher('original title'));
        self::assertSame([$id], $this->chercher('uberspiel'));
    }

    public function testLePourcentLitteralNEstPasUnJoker(): void
    {
        $avec = $this->jeu('Zzsearch 100% Fun');
        $this->jeu('Zzsearch 100 Funky');

        self::assertSame([$avec], $this->chercher('zzsearch 100% fun'));
        self::assertSame([], $this->chercher('zzsearch %'));
    }

    public function testLeTitreExactPuisLePrefixePassentAvantLeReste(): void
    {
        $contient = $this->jeu('Le grand Zzsearchrang');
        $prefixe = $this->jeu('Zzsearchrang Duel');
        $exact = $this->jeu('Zzsearchrang');

        self::assertSame([$exact, $prefixe, $contient], $this->chercher('zzsearchrang'));
    }

    public function testUneSaisieDeDeuxLettresFonctionne(): void
    {
        $id = $this->jeu('Zq');

        self::assertContains($id, $this->chercher('zq'));
    }

    /** @return list<int> */
    private function chercher(string $saisie): array
    {
        $repo = static::getContainer()->get(GameRepository::class);

        return array_map(static fn ($g) => $g->getId(), $repo->searchByName($saisie));
    }

    /** @param list<string> $alt */
    private function jeu(string $nom, ?string $original = null, array $alt = []): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, name_original, alt_names, categories, mechanics, action_verbs, audience_families, created_at) VALUES (?, ?, ?, ?::jsonb, '[]', '[]', '[]', '[]', NOW())",
            ['zzsr'.md5($nom), $nom, $original, json_encode($alt, \JSON_UNESCAPED_UNICODE)],
        );

        return (int) $conn->lastInsertId();
    }
}
