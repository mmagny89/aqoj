<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\WishSharingRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F32 : montrer mes envies de jeu aux autres membres sous un nom saisi. Opt-in ; désactiver ne touche pas aux envies.
 * La lecture croisée (« À emmener ») est F33 ; aucune liste par membre ici.
 */
class WishSharingController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/user/wish-sharing', name: 'api_user_wish_sharing_get', methods: ['GET'])]
    public function get(WishSharingRepository $sharing): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        // Le nom est celui du compte (Mon compte) ; sans nom, le partage ne peut pas être activé.
        return $this->json(['enabled' => $sharing->isEnabled($user), 'displayName' => $user->getDisplayName()]);
    }

    #[Route('/api/user/wish-sharing', name: 'api_user_wish_sharing_put', methods: ['PUT'])]
    public function put(
        Request $request,
        WishSharingRepository $sharing,
        RateLimiterFactoryInterface $wishSharingWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if (null !== ($tooMany = $this->consume($wishSharingWriteLimiter, $user->getId()))) {
            return $tooMany;
        }

        if (null === $user->getDisplayName()) {
            return $this->json(['error' => 'Renseignez d’abord votre nom affiché dans Mon compte.', 'code' => 'display_name_required'], 422);
        }

        $sharing->enable($user);

        return $this->json(['enabled' => true, 'displayName' => $user->getDisplayName()]);
    }

    #[Route('/api/user/wish-sharing', name: 'api_user_wish_sharing_delete', methods: ['DELETE'])]
    public function delete(WishSharingRepository $sharing, RateLimiterFactoryInterface $wishSharingWriteLimiter): Response
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if (null !== ($tooMany = $this->consume($wishSharingWriteLimiter, $user->getId()))) {
            return $tooMany;
        }

        $sharing->disable($user);

        return new Response(null, 204);
    }

    private function consume(RateLimiterFactoryInterface $limiter, int|string|null $key): ?JsonResponse
    {
        $limit = $limiter->create((string) $key)->consume();
        if ($limit->isAccepted()) {
            return null;
        }

        return $this->json(
            ['error' => 'Trop de modifications en peu de temps. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
        );
    }
}
