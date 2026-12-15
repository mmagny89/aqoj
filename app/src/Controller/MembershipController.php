<?php

declare(strict_types=1);

namespace App\Controller;

use App\Membership\AdhesionThrottledException;
use App\Membership\AdhesionUnavailableException;
use App\Membership\MembershipVerifier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Rattachement d'un compte existant à une adhésion (F11) : même vérification que l'inscription, auprès d'edj.
 * Route ouverte aux comptes encore sans adhésion (MembershipRequiredSubscriber l'exempte du 403 `adhesion_requise`).
 * On n'enregistre que le numéro et la fin de saison ; l'e-mail d'adhésion n'est ni conservé ni journalisé.
 */
final class MembershipController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/account/membership', name: 'api_account_membership', methods: ['POST'])]
    public function attach(Request $request, MembershipVerifier $verifier, EntityManagerInterface $em): JsonResponse
    {
        $user = $this->appUser();
        if (null === $user) {
            return $this->json(['error' => 'Non authentifié.'], 401);
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $ip = $request->getClientIp() ?? 'inconnue';

        try {
            $membership = $verifier->verify((string) ($data['membershipNumber'] ?? ''), (string) ($data['membershipEmail'] ?? ''), $ip, $user->getId());
        } catch (AdhesionThrottledException $e) {
            return $this->json(['error' => 'Trop de tentatives. Réessayez dans quelques minutes.'], 429, ['Retry-After' => (string) $e->retryAfter]);
        } catch (AdhesionUnavailableException) {
            return $this->json(['error' => MembershipVerifier::UNAVAILABLE_MESSAGE], 503);
        }
        if (null === $membership) {
            return $this->json(['error' => MembershipVerifier::REFUSED_MESSAGE], 422);
        }

        try {
            $user->attachMembership($membership->number, $membership->validUntil);
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            // Un autre compte a pris le numéro entre le contrôle et l'écriture.
            $verifier->recordFailure($membership->number, $ip);

            return $this->json(['error' => MembershipVerifier::REFUSED_MESSAGE], 422);
        }

        return $this->json($user);
    }
}
