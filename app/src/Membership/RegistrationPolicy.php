<?php

declare(strict_types=1);

namespace App\Membership;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Le mode d'inscription en vigueur : l'unique lecture de REGISTRATION_MODE. */
final readonly class RegistrationPolicy
{
    public function __construct(
        #[Autowire(env: 'REGISTRATION_MODE')]
        private string $rawMode,
    ) {
    }

    public function mode(): RegistrationMode
    {
        return RegistrationMode::fromEnv($this->rawMode);
    }
}
