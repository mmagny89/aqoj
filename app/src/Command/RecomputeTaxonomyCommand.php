<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\TaxonomyRecomputer;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:recompute-taxonomy',
    description: 'Recalcule verbes, attributs et familles grand public de tous les jeux (rejouable : une ligne inchangée n\'est pas réécrite).',
)]
class RecomputeTaxonomyCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TaxonomyRecomputer $recomputer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('batch-size', null, InputOption::VALUE_OPTIONAL, 'Nombre de jeux par lot', 200);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM game');
        if (0 === $total) {
            $io->info('Aucun jeu en base.');

            return Command::SUCCESS;
        }

        $io->progressStart($total);
        $report = $this->recomputer->recomputeAll(
            max(1, (int) $input->getOption('batch-size')),
            static fn (int $n) => $io->progressAdvance($n),
        );
        $io->progressFinish();
        $io->success(\sprintf('%d jeux examinés, %d réécrits.', $report['scanned'], $report['updated']));

        return Command::SUCCESS;
    }
}
