<?php

declare(strict_types=1);

namespace App\Membership;

/**
 * edj est injoignable, trop lent, mal configuré ou répond de travers : on ne sait pas, donc on ne crée rien.
 * Le message ne porte jamais de numéro, d'e-mail ni de corps de réponse.
 */
final class AdhesionUnavailableException extends \RuntimeException
{
}
