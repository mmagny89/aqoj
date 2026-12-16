<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Game;
use App\Service\RecommendationService;
use PHPUnit\Framework\TestCase;

final class GameSimilarityTest extends TestCase
{
    private RecommendationService $service;

    protected function setUp(): void
    {
        // computeSimilarity ne se sert d'aucune dépendance.
        $this->service = (new \ReflectionClass(RecommendationService::class))->newInstanceWithoutConstructor();
    }

    private function jeu(array $verbes = [], array $categories = [], array $mecaniques = [], float $complexite = 2.0, int $min = 2, int $max = 4, int $duree = 60): Game
    {
        return (new Game())
            ->setActionVerbs($verbes)->setCategories($categories)->setMechanics($mecaniques)
            ->setComplexity($complexite)->setMinPlayers($min)->setMaxPlayers($max)->setPlayingTime($duree);
    }

    public function testUnJeuIdentiqueVautCent(): void
    {
        $jeu = $this->jeu(['ouvriers', 'ressources'], ['Economic'], ['Worker Placement']);

        self::assertSame(100, $this->service->computeSimilarity($jeu, $jeu));
    }

    // F06-S01 : deux jeux ouvriers + ressources, score élevé ; un verbe structurant partagé pèse plus qu'un verbe ordinaire
    public function testUnVerbeStructurantPartagePeseTroisFoisUnVerbeOrdinaire(): void
    {
        $ref = $this->jeu(['ouvriers', 'ressources']);
        $memeMoteur = $this->jeu(['ouvriers']);
        $memeSupport = $this->jeu(['ressources']);

        self::assertGreaterThan(
            $this->service->computeSimilarity($ref, $memeSupport),
            $this->service->computeSimilarity($ref, $memeMoteur),
        );
    }

    public function testUneFichePauvreNeGagnePasDePointsGratuits(): void
    {
        $ref = $this->jeu(['ouvriers'], ['Economic'], ['Worker Placement']);
        $vide = $this->jeu(complexite: 0.0, min: 1, max: 1, duree: 0);
        $opposé = $this->jeu(['equipe'], ['Horror'], ['Cooperative Game'], complexite: 4.5, min: 6, max: 8, duree: 10);

        self::assertLessThanOrEqual(10, $this->service->computeSimilarity($ref, $vide));
        self::assertLessThanOrEqual(5, $this->service->computeSimilarity($ref, $opposé));
    }

    public function testLaComplexiteEtLaDureeRapprochentDeuxJeux(): void
    {
        $ref = $this->jeu(['chance'], complexite: 2.0, duree: 30);
        $proche = $this->jeu(['chance'], complexite: 2.2, duree: 35);
        $loin = $this->jeu(['chance'], complexite: 4.2, duree: 180);

        self::assertGreaterThan($this->service->computeSimilarity($ref, $loin), $this->service->computeSimilarity($ref, $proche));
    }

    // F06-S01 : le score est élevé et la raison cite les verbes communs en langage courant
    public function testDeuxJeuxOuvriersEtRessourcesSontTresProchesEtLaRaisonCiteLesVerbes(): void
    {
        $a = $this->jeu(['ouvriers', 'ressources'], ['Economic'], ['Worker Placement']);
        $b = $this->jeu(['ouvriers', 'ressources'], ['Economic'], ['Worker Placement'], complexite: 2.2);

        self::assertGreaterThanOrEqual(90, $this->service->computeSimilarity($a, $b));

        $raison = new \ReflectionMethod(RecommendationService::class, 'buildSimilarReason');
        $texte = $raison->invoke($this->service, $a, $b, 92);
        self::assertStringContainsString('placer ses ouvriers', $texte);
        self::assertStringContainsString('gérer ses ressources', $texte);
    }

    // F06-S02 : un seul jeu avec verbes, la mesure est écartée et les poids sont rééchelonnés
    public function testLaMesureDesVerbesEstEcarteeQuandUnSeulJeuEnA(): void
    {
        $avec = $this->jeu(['ouvriers'], ['Economic'], ['Worker Placement']);
        $sans = $this->jeu([], ['Economic'], ['Worker Placement']);

        // Verbes écartés (30 points) : catégories, mécaniques, complexité, joueurs et durée, identiques, valent 100 % de ce qui reste.
        self::assertSame(100, $this->service->computeSimilarity($avec, $sans));
    }
}
