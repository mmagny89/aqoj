<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Repository\MechanicMappingRepository;
use App\Service\ActionVerbResolver;
use App\Service\AudienceFamilies;
use PHPUnit\Framework\TestCase;

final class AudienceFamiliesTest extends TestCase
{
    /** @param string[] $cat @param string[] $mec @param string[] $verbs */
    private function familles(array $cat = [], array $mec = [], array $verbs = [], ?int $age = null, int $max = 4, ?array $best = null, int $duree = 0, float $poids = 0.0): array
    {
        return AudienceFamilies::compute($cat, $mec, $verbs, $age, $max, $best, $duree, $poids);
    }

    // F01-S01 : coopératif de 45 min, complexité 2
    public function testUnJeuCooperatifDe45MinutesEstCooperatifEtFamilialPasRapide(): void
    {
        $familles = $this->familles(mec: ['Cooperative Game'], duree: 45, poids: 2.0);

        self::assertSame(['cooperatif', 'familial'], $familles);
    }

    // Critère : Semi-Cooperative Game seul ne porte pas Coopératif
    public function testLeSemiCooperatifSeulNEstPasCooperatif(): void
    {
        self::assertNotContains('cooperatif', $this->familles(mec: ['Semi-Cooperative Game']));
    }

    // F01-S02
    public function testRapideA30MinutesSeulement(): void
    {
        self::assertContains('rapide', $this->familles(duree: 30));
        self::assertNotContains('rapide', $this->familles(duree: 31));
    }

    // Critère : durée 0 = inconnue, jamais Rapide
    public function testUneDureeInconnueNEstPasRapide(): void
    {
        self::assertNotContains('rapide', $this->familles(duree: 0));
    }

    // F01-S03
    public function testFamilialA25SeulementEtSansDonneeDePoids(): void
    {
        self::assertContains('familial', $this->familles(poids: 2.5));
        self::assertNotContains('familial', $this->familles(poids: 2.6));
        self::assertNotContains('familial', $this->familles(poids: 0.0));
    }

    // Règle : Familial exclut Enfants, âge > 12 et durée > 90
    public function testFamilialExclutEnfantsAgeEtDuree(): void
    {
        self::assertNotContains('familial', $this->familles(age: 5, poids: 2.0));
        self::assertNotContains('familial', $this->familles(age: 13, poids: 2.0));
        self::assertNotContains('familial', $this->familles(poids: 2.0, duree: 91));
        self::assertContains('familial', $this->familles(age: 12, poids: 2.0, duree: 90));
    }

    // F01-S04 : donnée absente = aucune famille, aucune exception
    public function testUnJeuNonEnrichiNAAucuneFamille(): void
    {
        self::assertSame([], AudienceFamilies::compute([], [], [], null, 1, null, 0, 0.0));
        self::assertSame([], AudienceFamilies::compute([], [], [], 0, 1, [], 0, 0.0));
    }

    // Critère : moteur ou ouvriers => Stratégie
    public function testUnVerbeStructurantDeStrategieDonneStrategie(): void
    {
        self::assertContains('strategie', $this->familles(verbs: ['moteur']));
        self::assertContains('strategie', $this->familles(verbs: ['ouvriers']));
        self::assertNotContains('strategie', $this->familles(verbs: ['cartes', 'chance']));
        self::assertContains('strategie', $this->familles(poids: 3.0));
        self::assertContains('strategie', $this->familles(cat: ['Wargame']));
    }

    // Critère : 2 joueurs au plus
    public function testDeuxJoueursMaximumDonneDuo(): void
    {
        self::assertContains('duo', $this->familles(max: 2));
        self::assertContains('duo', $this->familles(max: 4, best: [2]));
        self::assertNotContains('duo', $this->familles(max: 4, best: [2, 3]));
        self::assertNotContains('duo', $this->familles(max: 3));
    }

    // Critère : Children's Game ou âge minimum <= 6
    public function testEnfantsParCategorieOuParAge(): void
    {
        self::assertContains('enfants', $this->familles(cat: ['Children\'s Game']));
        self::assertContains('enfants', $this->familles(age: 6));
        self::assertNotContains('enfants', $this->familles(age: 7));
        self::assertNotContains('enfants', $this->familles(age: 0));
    }

    public function testEnqueteEtAmbiance(): void
    {
        self::assertContains('enquete', $this->familles(cat: ['Murder / Mystery']));
        self::assertContains('enquete', $this->familles(mec: ['Targeted Clues']));
        self::assertContains('ambiance', $this->familles(cat: ['Party Game']));
        self::assertContains('ambiance', $this->familles(mec: ['Mime']));
    }

    // Règle : trois familles au plus, dans l'ordre fixe de priorité
    public function testTroisFamillesAuPlusDansLOrdreDePriorite(): void
    {
        $familles = $this->familles(cat: ['Children\'s Game', 'Party Game'], mec: ['Cooperative Game'], max: 2, duree: 20, poids: 1.5);

        self::assertSame(['enfants', 'cooperatif', 'duo'], $familles);
    }

    // Critère : idempotent
    public function testDeuxCalculsDonnentLeMemeResultat(): void
    {
        $a = $this->familles(cat: ['Party Game'], duree: 20, poids: 1.5);

        self::assertSame($a, $this->familles(cat: ['Party Game'], duree: 20, poids: 1.5));
    }

    // F01-S04 / F05-S04 : mécaniques null, tout à 0, par le résolveur
    public function testLeResolveurAccepteDesMecaniquesNullSansException(): void
    {
        $repository = $this->createStub(MechanicMappingRepository::class);
        $repository->method('getMappings')->willReturn([]);
        $resolveur = new ActionVerbResolver($repository);

        $resultat = $resolveur->classify(null, null, null, 1, null, 0, 0.0);

        self::assertSame([], $resultat['verbs']);
        self::assertSame([], $resultat['audience']);
        self::assertFalse($resultat['solo']);
        self::assertFalse($resultat['campagne']);
    }
}
