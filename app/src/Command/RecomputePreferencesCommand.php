<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Service\UserPreferenceService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:recompute-preferences',
    description: 'Recalcule les préférences (verbes et familles grand public) de tous les membres ; les goûts déclarés ne sont pas touchés.',
)]
class RecomputePreferencesCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPreferenceService $preferences,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = 0;
        foreach ($this->users->findAll() as $user) {
            $this->preferences->recompute($user);
            ++$count;
        }
        $io->success(\sprintf('Préférences recalculées pour %d membres.', $count));

        return Command::SUCCESS;
    }
}
