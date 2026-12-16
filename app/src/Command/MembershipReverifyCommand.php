<?php

declare(strict_types=1);

namespace App\Command;

use App\Membership\AdhesionClient;
use App\Membership\AdhesionUnavailableException;
use App\Membership\RegistrationMode;
use App\Membership\RegistrationPolicy;
use App\Service\JobRunRecorder;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:membership:reverify',
    description: "Revérifie auprès d'edj les adhésions échues ou proches de l'échéance (F12)",
    help: <<<'HELP'
        Planifiée chaque nuit par le worker, en mode `adhesion` seulement. Pour chaque compte `member` rattaché
        (hors administrateurs et dispensés) dont la fin de saison est passée ou tombe dans les 7 jours, interroge
        edj par le numéro seul :
          - adhésion à jour : la date de fin est repoussée ;
          - sinon, si la fin de saison est dépassée de plus de 7 jours : compte marqué « adhésion expirée »
            (rien n'est supprimé, un nouveau rattachement le réactive) ; sinon le compte reste actif ;
          - edj injoignable : l'exécution s'arrête, aucun compte n'est modifié. Dès la 3e nuit consécutive,
            une alerte part à ALERT_EMAIL.
        Le journal des tâches ne reçoit que des compteurs, jamais un numéro ni une adresse.
        HELP,
)]
final readonly class MembershipReverifyCommand
{
    /** Marge entre la fin de saison et le blocage : le temps du renouvellement côté association. */
    private const GRACE_DAYS = 7;

    /** Nuits d'indisponibilité d'edj, consécutives, à partir desquelles l'alerte part. */
    private const ALERT_AFTER_NIGHTS = 3;

    /** 30 appels par minute côté edj : un appel toutes les 2,2 s reste sous le plafond. */
    private const PAUSE_MS = 2200;

    public function __construct(
        private Connection $connection,
        private AdhesionClient $client,
        private JobRunRecorder $recorder,
        private RegistrationPolicy $policy,
        #[Autowire(service: 'monolog.logger.jobs')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Pause entre deux appels à edj, en millisecondes (edj plafonne à 30 appels par minute et par adresse)')]
        int $pause = self::PAUSE_MS,
    ): int {
        if (RegistrationMode::Adhesion !== $this->policy->mode()) {
            $this->recorder->note(['skipped' => true]);
            $io->note("Le mode d'inscription n'exige pas l'adhésion : rien à revérifier.");

            return Command::SUCCESS;
        }

        $today = new \DateTimeImmutable('today');
        $accounts = $this->connection->fetchAllAssociative(
            "SELECT id, membership_valid_until FROM app_user
             WHERE membership_number IS NOT NULL AND NOT membership_expired AND NOT membership_exempt
               AND role = 'member' AND NOT is_admin
               AND (membership_valid_until IS NULL OR membership_valid_until <= :limit)
             ORDER BY id",
            ['limit' => $today->modify('+'.self::GRACE_DAYS.' days')->format('Y-m-d')],
        );

        $report = ['verifies' => 0, 'prolonges' => 0, 'expires' => 0, 'tolerees' => 0, 'erreurs' => 0, 'indisponible' => false];
        $blockBefore = $today->modify('-'.self::GRACE_DAYS.' days')->format('Y-m-d');

        foreach ($accounts as $index => $account) {
            // Le numéro n'est lu que pour l'appel : il ne sort jamais de cette boucle (ni journal, ni message).
            $number = (string) $this->connection->fetchOne('SELECT membership_number FROM app_user WHERE id = ?', [$account['id']]);
            if ($pause > 0 && $index > 0) {
                usleep($pause * 1000);
            }
            try {
                $until = $this->client->status($number, $today);
            } catch (AdhesionUnavailableException) {
                // edj ne répond pas : inutile d'insister compte par compte, et rien n'est modifié sur un doute.
                $report['indisponible'] = true;
                $report['erreurs'] = \count($accounts) - $index;
                break;
            }

            ++$report['verifies'];
            if (null !== $until) {
                $this->connection->executeStatement('UPDATE app_user SET membership_valid_until = ? WHERE id = ?', [$until->format('Y-m-d'), $account['id']]);
                ++$report['prolonges'];
            } elseif (null === $account['membership_valid_until'] || $account['membership_valid_until'] < $blockBefore) {
                $this->connection->executeStatement('UPDATE app_user SET membership_expired = TRUE WHERE id = ?', [$account['id']]);
                ++$report['expires'];
            } else {
                ++$report['tolerees'];
            }
        }

        if ($report['indisponible'] && $this->unavailableNightsBefore() >= self::ALERT_AFTER_NIGHTS - 1) {
            $this->logger->error(\sprintf("Revérification des adhésions : edj est injoignable depuis %d nuits, aucune adhésion n'a été revérifiée.", self::ALERT_AFTER_NIGHTS));
        }

        $this->recorder->note($report);
        $io->success(\sprintf(
            '%d compte(s) vérifié(s), %d prolongé(s), %d expiré(s), %d toléré(s), %d en erreur.',
            $report['verifies'],
            $report['prolonges'],
            $report['expires'],
            $report['tolerees'],
            $report['erreurs'],
        ));

        // Une panne d'edj n'est pas un échec de la tâche : l'alerte se décide ici, après trois nuits.
        return Command::SUCCESS;
    }

    /** Nombre de passages terminés, immédiatement avant celui-ci, où edj était injoignable (au plus ALERT_AFTER_NIGHTS - 1). */
    private function unavailableNightsBefore(): int
    {
        $flags = $this->connection->fetchFirstColumn(
            "SELECT COALESCE(metrics->>'indisponible' = 'true', FALSE) FROM job_run
             WHERE command = 'app:membership:reverify' AND finished_at IS NOT NULL
             ORDER BY started_at DESC, id DESC LIMIT ".(self::ALERT_AFTER_NIGHTS - 1),
        );

        $count = 0;
        foreach ($flags as $flag) {
            if (!$flag) {
                break;
            }
            ++$count;
        }

        return $count;
    }
}
