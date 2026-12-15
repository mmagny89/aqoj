<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\AssociationRecommendationRepository;
use App\Service\JobRunRecorder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:recommendations:purge',
    description: 'Supprime les recommandations signées expirées (60 jours)',
    help: 'Planifiée chaque nuit par le worker (F22). --dry-run compte sans rien supprimer.',
)]
final readonly class RecommendationsPurgeCommand
{
    public function __construct(
        private AssociationRecommendationRepository $recommendations,
        private JobRunRecorder $recorder,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(name: 'dry-run', description: 'Compter sans supprimer')]
        bool $dryRun = false,
    ): int {
        $count = $this->recommendations->purgeExpired($dryRun);
        $this->recorder->note(['dry_run' => $dryRun, 'recommandations' => $count]);
        $io->success(\sprintf('%s : %d recommandation(s) expirée(s).', $dryRun ? 'À supprimer' : 'Supprimé', $count));

        return Command::SUCCESS;
    }
}
