<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\NeighbourSnapshot;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:similarity:compare',
    description: 'Recalage des poids (F06) : photographie les cinq premiers voisins de jeux de référence (--save) ou les compare à une photographie antérieure (--against). Ne modifie aucun poids.',
)]
class CompareNeighboursCommand extends Command
{
    public function __construct(private readonly NeighbourSnapshot $snapshot)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('bgg-ids', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'Identifiants BGG des jeux de référence')
            ->addOption('save', null, InputOption::VALUE_REQUIRED, 'Écrit la photographie (JSON) dans ce fichier')
            ->addOption('against', null, InputOption::VALUE_REQUIRED, 'Compare l\'état actuel à cette photographie (JSON)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $save = $input->getOption('save');
        $against = $input->getOption('against');
        if (null === $save && null === $against) {
            $io->error('Donner --save <fichier> (avant) ou --against <fichier> (après).');

            return Command::INVALID;
        }

        $current = $this->snapshot->take(array_map('strval', $input->getArgument('bgg-ids')));

        if (null !== $save) {
            if (false === @file_put_contents($save, json_encode($current, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES))) {
                $io->error('Écriture impossible : '.$save);

                return Command::FAILURE;
            }
            $io->success(\sprintf('Photographie de %d jeux écrite dans %s.', \count($current), $save));
        }

        if (null !== $against) {
            $before = is_file($against) ? json_decode((string) file_get_contents($against), true) : null;
            if (!\is_array($before)) {
                $io->error('Photographie illisible : '.$against);

                return Command::FAILURE;
            }
            foreach (NeighbourSnapshot::compare($before, $current) as $bggId => $row) {
                $io->section(\sprintf('%s (%s) : %d voisins sur 5 conservés%s', $row['name'], $bggId, $row['kept'], $row['orderChanged'] ? ', ordre modifié' : ''));
                $io->writeln('  entrés : '.([] === $row['entered'] ? '—' : implode(', ', $row['entered'])));
                $io->writeln('  sortis : '.([] === $row['left'] ? '—' : implode(', ', $row['left'])));
            }
        }

        return Command::SUCCESS;
    }
}
