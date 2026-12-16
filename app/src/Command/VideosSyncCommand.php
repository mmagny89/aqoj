<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\JobRunRecorder;
use App\Video\VideoJobLock;
use App\Video\VideoSynchronizer;
use App\Video\YoutubeApiException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:videos:sync',
    description: 'Importe la playlist LudoChrono et rapproche les vidéos des jeux (F16)',
    help: <<<'HELP'
        Premier passage complet à la main, puis passe hebdomadaire planifiée (VIDEOS_SYNC_CRON). Une vidéo dont le
        titre (sans « Ludochrono - », sans accents ni casse) égale le nom d'un seul jeu de base est rattachée
        (`auto`) ; sinon elle reste `pending`. Un rattachement `manual` ou `detached` n'est jamais réécrit.
        Quota ou clé refusés : la passe s'arrête, rien n'est effacé, une alerte part à ALERT_EMAIL.
        Le journal des tâches ne reçoit que des compteurs, jamais la clé.
        HELP,
)]
final readonly class VideosSyncCommand
{
    public function __construct(
        private VideoSynchronizer $synchronizer,
        private VideoJobLock $lock,
        private JobRunRecorder $recorder,
        #[Autowire(service: 'monolog.logger.jobs')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->lock->acquire()) {
            $io->warning('Une autre synchronisation des vidéos est déjà en cours : ce passage est sauté.');
            $this->recorder->note(['skipped' => 'verrou vidéos pris']);

            return Command::SUCCESS;
        }

        try {
            $report = $this->synchronizer->sync();
        } catch (YoutubeApiException $e) {
            // Le message de l'exception ne contient jamais la clé.
            $this->recorder->note(['arret' => $e->reason, 'http' => $e->getCode()]);
            $this->logger->error('Synchronisation des vidéos interrompue : '.$e->getMessage());
            $io->error('Passe interrompue, rien n\'a été modifié : '.$e->getMessage());

            return Command::FAILURE;
        } finally {
            $this->lock->release();
        }

        $this->recorder->note($report);
        $io->success(\sprintf(
            '%d vidéo(s) vue(s), %d créée(s) ; rattachées : %d auto, %d manuelles ; en attente : %d ; indisponibles : %d.',
            $report['vues'],
            $report['creees'],
            $report['auto'],
            $report['manual'],
            $report['pending'],
            $report['indisponibles'],
        ));

        return Command::SUCCESS;
    }
}
