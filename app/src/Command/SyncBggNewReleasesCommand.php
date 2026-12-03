<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Game;
use App\Repository\GameRepository;
use App\Service\BggApiException;
use App\Service\BggApiService;
use App\Service\BggJobLock;
use App\Service\GameEnrichmentService;
use App\Service\JobRunRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tâche cron quotidienne : découverte des nouvelles sorties BGG.
 *
 * Sources :
 *   1. BGG Hot List (/xmlapi2/hot?type=boardgame) — top 50 jeux du moment
 *   2. BGG Top 100 de l'année en cours (/xmlapi2/search?type=boardgame&query=*)
 *      — filtré sur yearPublished = année courante
 *
 *   3. Extensions citées par des jeux enrichis mais absentes de la base (la fiche d'un
 *      jeu ne va plus les chercher chez BGG pendant la requête du joueur).
 *
 * Pour chaque jeu découvert absent de la base : enrichissement complet immédiat.
 * Les jeux déjà présents sont ignorés (ils seront resynchronisés par app:bgg:enrich-pending --mode=resync).
 */
#[AsCommand(
    name: 'app:bgg:sync-new',
    description: 'Importe les nouvelles sorties BGG (Hot List + top de l\'année)',
)]
class SyncBggNewReleasesCommand extends Command
{
    /** Extensions citées mais absentes de la base, importées à chaque passage au plus. */
    private const MISSING_EXPANSIONS_PER_RUN = 100;

    public function __construct(
        private readonly GameRepository $repository,
        private readonly BggApiService $bggApi,
        private readonly GameEnrichmentService $enrichment,
        private readonly EntityManagerInterface $em,
        private readonly BggJobLock $lock,
        private readonly JobRunRecorder $recorder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->lock->acquire()) {
            $io->warning('Une autre tâche BGG est déjà en cours : ce passage est sauté.');
            $this->recorder->note(['skipped' => 'verrou BGG pris']);

            return Command::SUCCESS;
        }

        try {
            return $this->discover($io);
        } finally {
            $this->lock->release();
        }
    }

    private function discover(SymfonyStyle $io): int
    {
        $io->title('Sync BGG — nouvelles sorties');

        $discovered = [];

        // ── 1. BGG Hot List ─────────────────────────────────────────────────
        $io->section('Hot List BGG');
        try {
            $hotIds = $this->bggApi->fetchHotList();
            $io->text(\sprintf('%d jeux dans la Hot List.', \count($hotIds)));
            $discovered = array_merge($discovered, $hotIds);
        } catch (\Throwable $e) {
            $io->warning('Impossible de récupérer la Hot List : '.$e->getMessage());
        }

        // ── 2. Nouveautés de l'année courante ────────────────────────────────
        $io->section('Nouveautés '.date('Y'));
        try {
            $currentYear = (int) date('Y');
            $newIds = [];
            foreach (['game', 'jeu', 'spiel'] as $term) {
                $found = $this->bggApi->searchByYear($term, $currentYear);
                $newIds = array_merge($newIds, $found);
                if (\count($newIds) >= 100) {
                    break;
                }
            }
            $newIds = array_values(array_unique($newIds));
            $io->text(\sprintf('%d jeux publiés en %d trouvés sur BGG.', \count($newIds), $currentYear));
            $discovered = array_merge($discovered, $newIds);
        } catch (\Throwable $e) {
            $io->warning('Impossible de récupérer les nouveautés : '.$e->getMessage());
        }

        // ── Dédoublonnage et filtrage des inconnus ───────────────────────────
        $uniqueIds = array_values(array_unique($discovered));

        // On ne garde que les IDs absents de notre base
        $existingIds = $this->repository->findExistingBggIds($uniqueIds);
        $newIds = array_values(array_diff($uniqueIds, $existingIds));

        // ── 3. Extensions citées mais absentes ───────────────────────────────
        $missingExpansions = $this->repository->findMissingExpansionBggIds(self::MISSING_EXPANSIONS_PER_RUN);
        $io->text(\sprintf('%d extension(s) citée(s) mais absente(s) de la base.', \count($missingExpansions)));
        $newIds = array_values(array_unique([...$newIds, ...$missingExpansions]));

        $io->text(\sprintf(
            '%d IDs récupérés, %d déjà en base → %d nouveaux à importer.',
            \count($uniqueIds),
            \count($existingIds),
            \count($newIds)
        ));

        $this->recorder->note(['decouverts' => \count($uniqueIds), 'deja_en_base' => \count($existingIds), 'nouveaux' => \count($newIds)]);

        if (empty($newIds)) {
            $io->success('Aucune nouveauté à importer.');

            return Command::SUCCESS;
        }

        // ── Import des nouveaux jeux ─────────────────────────────────────────
        $imported = 0;
        $errors = 0;

        foreach (array_chunk($newIds, 20) as $chunk) {
            if ($this->recorder->stopRequested()) {
                $io->warning('Arrêt demandé par un administrateur.');
                $this->recorder->note(['arret_demande' => true]);
                break;
            }

            try {
                $gamesData = $this->bggApi->fetchGamesDetails($chunk);
                foreach ($gamesData as $data) {
                    // Ignorer si déjà entré en base par concurrence
                    if ($this->repository->existsByBggId($data['bggId'])) {
                        continue;
                    }
                    $game = $this->enrichment->hydrate(new Game(), $data)->markDiscovered();
                    $this->em->persist($game);
                    ++$imported;
                }
                $this->em->flush();
                $this->em->clear();
            } catch (BggApiException $e) {
                $io->error('Arrêt : '.$e->getMessage());
                $this->recorder->note(['importes' => $imported, 'erreurs' => $errors, 'arret_bgg' => $e->getMessage()]);

                return Command::FAILURE;
            } catch (\Throwable $e) {
                $errors += \count($chunk);
                $io->warning('Erreur lot : '.$e->getMessage());
            }
        }

        $this->recorder->note(['importes' => $imported, 'erreurs' => $errors]);
        $io->success(\sprintf('%d nouveaux jeux importés, %d erreurs.', $imported, $errors));

        return Command::SUCCESS;
    }
}
