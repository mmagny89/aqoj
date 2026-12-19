<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Game;
use App\Service\GameSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameSummaryTest extends TestCase
{
    // F14-S01 : jeu complet, tous les morceaux dans l'ordre
    public function testUnJeuCompletDonneTousLesMorceauxDansLOrdre(): void
    {
        $jeu = (new Game())
            ->setAudienceFamilies(['familial', 'ambiance', 'rapide'])
            ->setMinPlayers(2)->setMaxPlayers(4)->setBestPlayers([3])
            ->setPlayingTime(45)->setMinAge(8)->setComplexity(1.8)
            ->setActionVerbs(['tuiles', 'ressources', 'cartes']);

        self::assertSame(
            'Familial, Ambiance, Rapide. 2 à 4 joueurs (idéal à 3). 45 min. Dès 8 ans. Niveau Facile. On y pose des tuiles et on gère ses ressources.',
            GameSummary::text($jeu),
        );
    }

    // Fiche : sans les faits clés, affichés à côté, le résumé ne garde que familles et gestes
    public function testSansLesFaitsLeResumeNeRepetePasLesChiffres(): void
    {
        $jeu = (new Game())
            ->setAudienceFamilies(['familial'])
            ->setMinPlayers(2)->setMaxPlayers(4)->setBestPlayers([2])
            ->setPlayingTime(45)->setMinAge(8)->setComplexity(1.8)
            ->setActionVerbs(['tuiles']);

        self::assertSame('Familial. On y pose des tuiles.', GameSummary::text($jeu, withFacts: false));
    }

    // Behind : un jeu d'enquête en équipe ne fait pas bluffer, il fait déduire
    public function testUnJeuCooperatifNeBluffePas(): void
    {
        $jeu = (new Game())->setAudienceFamilies(['cooperatif', 'enquete'])->setActionVerbs(['bluff', 'equipe']);

        self::assertSame('Coopératif, Enquête. On y déduit et on joue ensemble.', GameSummary::text($jeu, withFacts: false));
    }

    // Revue : les joueurs 1/1 par défaut d'une fiche jamais enrichie ne s'affichent pas
    public function testLesJoueursParDefautNeSAffichentPas(): void
    {
        self::assertSame('', GameSummary::text(new Game()));
    }

    // F14-S02 : non enrichi, ni niveau ni durée, aucun « 0 »
    public function testUnJeuNonEnrichiOmetNiveauEtDuree(): void
    {
        $jeu = (new Game())->setMinPlayers(2)->setMaxPlayers(5)->setPlayingTime(0)->setComplexity(0.0);

        $texte = GameSummary::text($jeu);

        self::assertSame('2 à 5 joueurs.', $texte);
        self::assertStringNotContainsString('0', $texte);
        self::assertStringNotContainsString('Niveau', $texte);
    }

    /** F14-S03 : les bornes 2 et 3 sont incluses dans le niveau inférieur */
    #[DataProvider('bornes')]
    public function testLesBornesDeNiveau(float $complexite, ?string $niveau): void
    {
        self::assertSame($niveau, GameSummary::level($complexite));
    }

    /** @return iterable<string, array{float, ?string}> */
    public static function bornes(): iterable
    {
        yield '0 = aucun' => [0.0, null];
        yield '2,0 = Facile' => [2.0, 'Facile'];
        yield '2,01 = Intermédiaire' => [2.01, 'Intermédiaire'];
        yield '3,0 = Intermédiaire' => [3.0, 'Intermédiaire'];
        yield '3,01 = Expert' => [3.01, 'Expert'];
    }

    // F14-S04 : aucune donnée exploitable, texte vide
    public function testAucuneDonneeDonneUnTexteVide(): void
    {
        $jeu = (new Game())->setMinPlayers(0)->setMaxPlayers(0)->setPlayingTime(0)->setComplexity(0.0);

        self::assertSame('', GameSummary::text($jeu));
    }

    public function testLesIdealsMultiplesEtLesDureesLongues(): void
    {
        $jeu = (new Game())->setMinPlayers(3)->setMaxPlayers(6)->setBestPlayers([4, 5])->setPlayingTime(90);

        self::assertSame('3 à 6 joueurs (idéal à 4 ou 5). 1 h 30.', GameSummary::text($jeu));
    }
}
