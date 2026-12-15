<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Repository\MechanicMappingRepository;
use App\Service\ActionVerbs;
use App\Service\MechanicFamilyResolver;
use PHPUnit\Framework\TestCase;

final class MechanicFamilyResolverTest extends TestCase
{
    private MechanicFamilyResolver $resolver;

    protected function setUp(): void
    {
        $repository = $this->createStub(MechanicMappingRepository::class);
        $repository->method('getMappings')->willReturn([
            'Worker Placement' => ['action' => 'ouvriers', 'attribute' => null],
            'Trading' => ['action' => 'ressources', 'attribute' => null],
            'Market' => ['action' => 'ressources', 'attribute' => null],
            'Dice Rolling' => ['action' => 'chance', 'attribute' => null],
            'Hand Management' => ['action' => 'cartes', 'attribute' => null],
            'Tile Placement' => ['action' => 'tuiles', 'attribute' => null],
            'Solo / Solitaire Game' => ['action' => null, 'attribute' => 'solo'],
            'Legacy Game' => ['action' => null, 'attribute' => 'campagne'],
            'Semi-Cooperative Game' => ['action' => null, 'attribute' => null],
        ]);

        $this->resolver = new MechanicFamilyResolver($repository);
    }

    // F04-S01
    public function testDeuxVerbesDifferentsSontOrdonnesParNombreDeMecaniques(): void
    {
        $result = $this->resolver->resolve(['Trading', 'Market', 'Worker Placement']);

        self::assertSame(['ressources', 'ouvriers'], $result['verbs']);
    }

    // F04-S01 : à égalité, le verbe structurant passe devant
    public function testAEgaliteLeVerbeStructurantPassePremier(): void
    {
        $result = $this->resolver->resolve(['Dice Rolling', 'Trading', 'Hand Management']);

        self::assertSame(['cartes', 'ressources', 'chance'], $result['verbs']);
    }

    // Critère : Worker Placement + Trading rend ouvriers puis ressources
    public function testWorkerPlacementEtTradingRendentOuvriersPuisRessources(): void
    {
        $result = $this->resolver->resolve(['Trading', 'Worker Placement']);

        self::assertSame(['ouvriers', 'ressources'], $result['verbs']);
        self::assertSame(['placer ses ouvriers', 'gérer ses ressources'], ActionVerbs::summary($result['verbs']));
    }

    // F04-S02
    public function testLeResumeNeRendQueDeuxVerbesAuPlus(): void
    {
        $verbs = ['ouvriers', 'cartes', 'tuiles', 'chance'];

        self::assertCount(2, ActionVerbs::summary($verbs));
        self::assertSame(['placer ses ouvriers', 'jouer ses cartes'], ActionVerbs::summary($verbs));
    }

    // F04-S03
    public function testUneMecaniqueInconnueEstIgnoreeEtListeeACLasser(): void
    {
        $result = $this->resolver->resolve(['Mécanique inconnue', 'Worker Placement']);

        self::assertSame(['ouvriers'], $result['verbs']);
        self::assertSame(['Mécanique inconnue'], $result['unknown']);
    }

    public function testUneSeuleMecaniqueInconnueNeChangeAucunVerbe(): void
    {
        $result = $this->resolver->resolve(['Mécanique inconnue']);

        self::assertSame([], $result['verbs']);
        self::assertFalse($result['solo']);
        self::assertFalse($result['campagne']);
    }

    // Critère : Solo / Solitaire Game = attribut solo, aucun verbe
    public function testSoloEstUnAttributEtPasUnVerbe(): void
    {
        $result = $this->resolver->resolve(['Solo / Solitaire Game']);

        self::assertSame([], $result['verbs']);
        self::assertTrue($result['solo']);
        self::assertFalse($result['campagne']);
    }

    public function testLegacyEstUnAttributCampagne(): void
    {
        $result = $this->resolver->resolve(['Legacy Game']);

        self::assertSame([], $result['verbs']);
        self::assertTrue($result['campagne']);
    }

    // F04-S07
    public function testSemiCooperatifSeulNeDonneAucunVerbe(): void
    {
        $result = $this->resolver->resolve(['Semi-Cooperative Game']);

        self::assertSame([], $result['verbs']);
        self::assertNotContains('equipe', $result['verbs']);
        self::assertSame([], $result['unknown']);
    }

    public function testLesVerbesStructurantsSontLesSixPremiers(): void
    {
        self::assertSame(\array_slice(array_keys(ActionVerbs::LABELS), 0, 6), ActionVerbs::STRUCTURANTS);
        self::assertCount(13, ActionVerbs::LABELS);
    }
}
