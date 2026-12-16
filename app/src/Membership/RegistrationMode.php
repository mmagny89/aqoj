<?php

declare(strict_types=1);

namespace App\Membership;

/**
 * Qui peut créer un compte (variable REGISTRATION_MODE). Une valeur absente ou inconnue retombe sur
 * `adhesion`, le plus fermé : un oubli ou une faute de frappe ne doit jamais ouvrir l'inscription.
 */
enum RegistrationMode: string
{
    /** Numéro d'adhérent et e-mail d'adhésion vérifiés auprès d'edj ; le code d'invitation reste une seconde voie. */
    case Adhesion = 'adhesion';
    /** Code d'invitation obligatoire, sans appel à edj. */
    case Code = 'code';
    /** Inscription libre (développement, tests) : aucune adhésion, code facultatif. */
    case Libre = 'libre';

    public static function fromEnv(string $value): self
    {
        return self::tryFrom(strtolower(trim($value))) ?? self::Adhesion;
    }
}
