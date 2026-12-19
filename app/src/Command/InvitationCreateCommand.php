<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\InvitationCode;
use App\Enum\UserRole;
use App\Repository\InvitationCodeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:invitation:create', description: "Crée un code d'invitation pour l'inscription")]
final readonly class InvitationCreateCommand
{
    public function __construct(private InvitationCodeRepository $invitations, private EntityManagerInterface $em)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Libellé : « Soirée du 12 octobre », « Pour Camille »')]
        string $label,
        #[Option(description: 'Rôle accordé : member ou vip')]
        string $role = 'member',
        #[Option(description: "Nombre d'usages")]
        int $uses = 1,
        #[Option(description: 'Date limite AAAA-MM-JJ (fin de journée)')]
        ?string $until = null,
        #[Option(description: "Dispense d'adhésion : le compte créé n'a pas à être adhérent")]
        bool $dispense = false,
        #[Option(description: 'Le compte créé devient animateur')]
        bool $animator = false,
    ): int {
        $parsed = UserRole::tryFrom($role);
        if (null === $parsed || $uses < 1 || '' === trim($label)) {
            $io->error('Libellé obligatoire, rôle member ou vip, au moins un usage.');

            return Command::FAILURE;
        }

        $expiresAt = null;
        if (null !== $until) {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $until);
            if (false === $day) {
                $io->error('Date limite : AAAA-MM-JJ.');

                return Command::FAILURE;
            }
            $expiresAt = $day->modify('+1 day');
        }

        $code = new InvitationCode($this->invitations->generateCode(), trim($label), $parsed, $uses, $expiresAt);
        $code->setDispenseAdhesion($dispense);
        $code->setGrantsAnimator($animator);
        $this->em->persist($code);
        $this->em->flush();

        $io->success(\sprintf('Code %s (%s, %d usage%s%s).', InvitationCodeRepository::format($code->getCode()), $parsed->label(), $uses, $uses > 1 ? 's' : '', ($dispense ? ", dispense d'adhésion" : '').($animator ? ', animateur' : '')));

        return Command::SUCCESS;
    }
}
