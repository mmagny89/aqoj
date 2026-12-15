<?php

declare(strict_types=1);

namespace App\Membership;

/** Trop d'échecs de vérification : le contrôleur répond 429 avec `Retry-After`. */
final class AdhesionThrottledException extends \RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Trop de tentatives.');
    }
}
