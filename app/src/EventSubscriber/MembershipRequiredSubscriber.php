<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Membership\RegistrationMode;
use App\Membership\RegistrationPolicy;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Obligation d'adhésion pour les comptes existants (F11) : en mode `adhesion`, un compte `member` sans numéro
 * rattaché ni dispense reçoit 403 `adhesion_requise` sur toute l'API, sauf `/api/auth/*` (connexion, session,
 * `/api/auth/me`) et `POST /api/account/membership`, par où il se met en règle. Rien n'est supprimé. Les rôles
 * `vip` et l'administration ne sont jamais bloqués. Un compte dont l'adhésion a expiré (F12) est traité de même.
 *
 * S'exécute juste après le pare-feu (priorité 8), qui a posé l'utilisateur. Un visiteur anonyme n'est pas concerné :
 * `access_control` répond déjà 401.
 */
final class MembershipRequiredSubscriber implements EventSubscriberInterface
{
    public const CODE = 'adhesion_requise';

    public function __construct(
        private readonly RegistrationPolicy $policy,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!$event->isMainRequest() || !str_starts_with($path, '/api/') || str_starts_with($path, '/api/auth/')) {
            return;
        }
        if ('/api/account/membership' === $path && $request->isMethod('POST')) {
            return;
        }
        // Droits sur ses propres données (RGPD) : l'export et la suppression du compte restent ouverts à un
        // compte sans adhésion ou expiré, comme le changement de mot de passe.
        if (\in_array($path, ['/api/user/export', '/api/user/account', '/api/user/password'], true)) {
            return;
        }
        if (RegistrationMode::Adhesion !== $this->policy->mode()) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User || !$user->requiresMembership()) {
            return;
        }

        // Adhésion non renouvelée (F12) : même code, message propre ; le formulaire de rattachement réactive le compte.
        $event->setResponse(new JsonResponse([
            'error' => $user->isMembershipExpired()
                ? "Votre adhésion n'est plus à jour. Renouvelez-la auprès de l'association, puis rattachez-la à nouveau."
                : "Votre adhésion à l'association doit être rattachée à votre compte pour continuer.",
            'code' => self::CODE,
            'expired' => $user->isMembershipExpired(),
        ], 403));
    }
}
