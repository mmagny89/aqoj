<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserRole;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements \JsonSerializable, UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $passwordHash;

    #[ORM\Column(length: 100, nullable: true, unique: true)]
    private ?string $bggUsername = null;

    /** Nom affiché aux autres membres (invité, envies, volontaire pour expliquer, signature) : un seul pour tout le site. */
    #[ORM\Column(name: 'display_name', length: 40, nullable: true)]
    private ?string $displayName = null;

    #[ORM\ManyToMany(targetEntity: Game::class)]
    #[ORM\JoinTable(name: 'user_game')]
    private Collection $games;

    #[ORM\Column(options: ['default' => false])]
    private bool $isAdmin = false;

    /** Animateur : peut écrire le mot de l'asso, sans accès à l'administration (F13). */
    #[ORM\Column(options: ['default' => false])]
    private bool $isAnimator = false;

    #[ORM\Column(length: 20, enumType: UserRole::class, options: ['default' => 'member'])]
    private UserRole $role = UserRole::Member;

    /** Le code d'invitation avec lequel le compte a été créé (null : compte antérieur ou créé en ligne de commande). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?InvitationCode $invitationCode = null;

    /**
     * Numéro d'adhérent VÉRIFIÉ auprès d'edj (F11), unique : un numéro = un compte. L'e-mail d'adhésion n'est jamais conservé.
     */
    #[ORM\Column(length: 16, nullable: true, unique: true)]
    private ?string $membershipNumber = null;

    /** Fin de la saison d'adhésion annoncée par edj lors de la dernière vérification. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $membershipValidUntil = null;

    /** Dispensé d'adhésion par le code d'invitation d'origine (case « dispense d'adhésion »). */
    #[ORM\Column(options: ['default' => false])]
    private bool $membershipExempt = false;

    /**
     * Adhésion non renouvelée (F12) : posée par la revérification nocturne, levée par un nouveau rattachement.
     * Le compte, la ludothèque et les goûts restent intacts ; seul l'accès à l'API est fermé.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $membershipExpired = false;

    /** Date de confirmation de l'adresse par le lien reçu par e-mail ; null tant qu'elle n'est pas confirmée. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /** Les jetons de session émis avant cette date ne valent plus : un changement de mot de passe déconnecte les autres appareils. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $passwordChangedAt = null;

    /** Fin de l'accueil de première connexion (nom, visibilité, goûts) ; null tant qu'il reste à faire. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $onboardedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([
            'ROLE_USER',
            ...$this->role->securityRoles(),
            ...($this->isAdmin ? ['ROLE_ADMIN'] : []),
            ...($this->isAnimator ? ['ROLE_ANIMATOR'] : []),
        ]));
    }

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->games = new ArrayCollection();
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'bggUsername' => $this->bggUsername,
            'displayName' => $this->displayName,
            'isAdmin' => $this->isAdmin,
            'isAnimator' => $this->isAnimator,
            'role' => $this->role->value,
            'membershipNumber' => $this->membershipNumber,
            'membershipValidUntil' => $this->membershipValidUntil?->format('Y-m-d'),
            'membershipExpired' => $this->membershipExpired,
            'emailVerified' => null !== $this->emailVerifiedAt,
            'onboarded' => null !== $this->onboardedAt,
            'createdAt' => $this->createdAt->format('c'),
        ];
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function setDisplayName(?string $displayName): static
    {
        $this->displayName = $displayName;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $hash): static
    {
        $this->passwordHash = $hash;

        return $this;
    }

    /** Changement de mot de passe d'un compte existant : date l'événement, qui révoque les anciens jetons de session. */
    public function changePasswordHash(string $hash): static
    {
        $this->passwordHash = $hash;
        $this->passwordChangedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getPasswordChangedAt(): ?\DateTimeImmutable
    {
        return $this->passwordChangedAt;
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function markEmailVerified(): static
    {
        $this->emailVerifiedAt ??= new \DateTimeImmutable();

        return $this;
    }

    public function isOnboarded(): bool
    {
        return null !== $this->onboardedAt;
    }

    public function markOnboarded(): static
    {
        $this->onboardedAt ??= new \DateTimeImmutable();

        return $this;
    }

    public function getMembershipNumber(): ?string
    {
        return $this->membershipNumber;
    }

    public function getMembershipValidUntil(): ?\DateTimeImmutable
    {
        return $this->membershipValidUntil;
    }

    /** Adhésion vérifiée par edj : le numéro et la fin de saison, rien d'autre. */
    public function attachMembership(string $number, \DateTimeImmutable $validUntil): static
    {
        $this->membershipNumber = $number;
        $this->membershipValidUntil = $validUntil;
        $this->membershipExpired = false;

        return $this;
    }

    public function isMembershipExpired(): bool
    {
        return $this->membershipExpired;
    }

    /** Adhésion non renouvelée : l'accès se ferme (403 `adhesion_requise`) jusqu'à un nouveau rattachement. */
    public function expireMembership(): static
    {
        $this->membershipExpired = true;

        return $this;
    }

    public function isMembershipExempt(): bool
    {
        return $this->membershipExempt;
    }

    public function setMembershipExempt(bool $exempt): static
    {
        $this->membershipExempt = $exempt;

        return $this;
    }

    /**
     * Vrai pour un compte `member` qui n'a ni adhésion rattachée ni dispense, ou dont l'adhésion a expiré (F12) :
     * en mode `adhesion`, l'API lui est fermée hors rattachement. Les rôles `vip` et l'administration en sont exemptés.
     */
    public function requiresMembership(): bool
    {
        return UserRole::Member === $this->role && !$this->isAdmin && !$this->membershipExempt
            && (null === $this->membershipNumber || $this->membershipExpired);
    }

    public function getBggUsername(): ?string
    {
        return $this->bggUsername;
    }

    public function setBggUsername(?string $bggUsername): static
    {
        $this->bggUsername = $bggUsername;

        return $this;
    }

    public function getGames(): Collection
    {
        return $this->games;
    }

    public function addGame(Game $game): static
    {
        if (!$this->games->contains($game)) {
            $this->games->add($game);
        }

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isAdmin(): bool
    {
        return $this->isAdmin;
    }

    public function setIsAdmin(bool $v): static
    {
        $this->isAdmin = $v;

        return $this;
    }

    public function isAnimator(): bool
    {
        return $this->isAnimator;
    }

    public function setIsAnimator(bool $v): static
    {
        $this->isAnimator = $v;

        return $this;
    }

    public function getRole(): UserRole
    {
        return $this->role;
    }

    public function setRole(UserRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function isVip(): bool
    {
        return UserRole::Vip === $this->role;
    }

    public function getInvitationCode(): ?InvitationCode
    {
        return $this->invitationCode;
    }

    public function setInvitationCode(?InvitationCode $code): static
    {
        $this->invitationCode = $code;

        return $this;
    }
}
