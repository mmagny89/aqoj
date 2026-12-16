<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Comptes de test de l'environnement de développement, un par rôle, au mot de passe commun.
 * Refuse de tourner hors `APP_ENV=dev` : le mot de passe est public, il ne doit jamais atteindre un vrai serveur.
 */
#[AsCommand(
    name: 'app:dev:seed-users',
    description: 'Crée (ou remet à jour) un compte de test par rôle, mot de passe commun. Dev seulement.',
)]
class DevSeedUsersCommand extends Command
{
    public const PASSWORD = 'dev-aqoj-2026';

    /** @var array<string, array{role: UserRole, admin: bool}> */
    public const ACCOUNTS = [
        'membre@aqoj.test' => ['role' => UserRole::Member, 'admin' => false],
        'vip@aqoj.test' => ['role' => UserRole::Vip, 'admin' => false],
        'admin@aqoj.test' => ['role' => UserRole::Member, 'admin' => true],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ('dev' !== $this->environment) {
            $io->error(\sprintf('Réservé à APP_ENV=dev (environnement actuel : %s).', $this->environment));

            return Command::FAILURE;
        }

        $rows = [];
        foreach (self::ACCOUNTS as $email => $account) {
            $user = $this->users->findOneBy(['email' => $email]);
            $created = null === $user;
            $user ??= (new User())->setEmail($email);
            $user
                ->setPasswordHash(password_hash(self::PASSWORD, \PASSWORD_BCRYPT, ['cost' => 4]))
                ->setRole($account['role'])
                ->setIsAdmin($account['admin']);
            if (!$user->isEmailVerified()) {
                $user->markEmailVerified();
            }
            $this->em->persist($user);
            $rows[] = [$email, $account['admin'] ? 'admin' : $account['role']->value, $created ? 'créé' : 'mis à jour'];
        }
        $this->em->flush();

        $io->table(['E-mail', 'Rôle', 'État'], $rows);
        $io->success('Mot de passe commun : '.self::PASSWORD);

        return Command::SUCCESS;
    }
}
