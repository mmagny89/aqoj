<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:user:animator',
    description: "Donne ou retire le rôle d'animateur",
    help: "L'animateur écrit le mot de l'asso sans accéder à l'administration. Le rôle ne se donne que par cette commande.",
)]
final readonly class UserAnimatorCommand
{
    public function __construct(private UserRepository $users, private EntityManagerInterface $em)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Adresse e-mail du compte')]
        string $email,
        #[Option(description: 'Retirer le rôle au lieu de le donner')]
        bool $revoke = false,
    ): int {
        $user = $this->users->findByEmail(strtolower(trim($email)));
        if (null === $user) {
            $io->error('Compte introuvable.');

            return Command::FAILURE;
        }

        $user->setIsAnimator(!$revoke);
        $this->em->flush();
        $io->success(\sprintf('%s %s.', $user->getEmail(), $revoke ? "n'est plus animateur" : 'est animateur'));

        return Command::SUCCESS;
    }
}
