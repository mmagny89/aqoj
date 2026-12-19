<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Game;
use App\Repository\GameRepository;
use App\Service\ActionVerbResolver;
use App\Service\BggApiService;
use App\Service\GameEnrichmentService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class GameEnrichmentNeedTest extends TestCase
{
    private function service(): GameEnrichmentService
    {
        return new GameEnrichmentService(
            $this->createStub(BggApiService::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(ActionVerbResolver::class),
            $this->createStub(GameRepository::class),
        );
    }

    public function testUneFicheDuCsvSansEssaiRecentDemandeUnEnrichissement(): void
    {
        $jeu = (new Game())->setSource('bgg_csv');

        self::assertTrue($this->service()->needsEnrichment($jeu));
    }

    public function testUnEssaiDeMoinsDUnJourEcarteLEnrichissement(): void
    {
        $jeu = (new Game())->setSource('bgg_csv')->setLastFetchAttemptAt(new \DateTimeImmutable('-2 hours'));

        self::assertFalse($this->service()->needsEnrichment($jeu));
    }

    public function testUnEssaiVieuxDePlusDUnJourRedemandeUnEnrichissement(): void
    {
        $jeu = (new Game())->setSource('bgg_csv')->setLastFetchAttemptAt(new \DateTimeImmutable('-2 days'));

        self::assertTrue($this->service()->needsEnrichment($jeu));
    }

    public function testUneFicheDejaEnrichieNeDemandeRien(): void
    {
        $jeu = (new Game())->setSource('bgg_api')->setMechanics(['Deck Building']);

        self::assertFalse($this->service()->needsEnrichment($jeu));
    }
}
