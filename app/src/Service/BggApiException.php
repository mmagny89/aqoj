<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Échec d'un appel BGG. Le code porte le statut HTTP (0 = BGG injoignable).
 */
final class BggApiException extends \RuntimeException
{
}
