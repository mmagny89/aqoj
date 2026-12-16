<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MechanicMappingRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MechanicMappingRepository::class)]
#[ORM\Table(name: 'mechanic_mapping')]
class MechanicMapping implements \JsonSerializable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, unique: true)]
    private string $bggMechanic;

    /** Verbe d'action (clé de ActionVerbs::LABELS) ; null = neutre. */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $action = null;

    /** Attribut du jeu (solo, campagne) ; null = aucun. Exclusif avec le verbe. */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $attribute = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $description = null;

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'bggMechanic' => $this->bggMechanic,
            'action' => $this->action,
            'attribute' => $this->attribute,
            'description' => $this->description,
        ];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBggMechanic(): string
    {
        return $this->bggMechanic;
    }

    public function setBggMechanic(string $v): static
    {
        $this->bggMechanic = $v;

        return $this;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(?string $v): static
    {
        $this->action = $v;

        return $this;
    }

    public function getAttribute(): ?string
    {
        return $this->attribute;
    }

    public function setAttribute(?string $v): static
    {
        $this->attribute = $v;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $v): static
    {
        $this->description = $v;

        return $this;
    }
}
