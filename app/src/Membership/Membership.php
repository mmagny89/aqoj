<?php

declare(strict_types=1);

namespace App\Membership;

/** Une adhésion à jour confirmée par edj : le numéro (normalisé) et la fin de saison. Jamais l'e-mail. */
final readonly class Membership
{
    public function __construct(
        public string $number,
        public \DateTimeImmutable $validUntil,
    ) {
    }
}
