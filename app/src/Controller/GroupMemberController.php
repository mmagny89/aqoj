<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\GroupMemberRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Invités choisis parmi les membres (F24) : la liste (identifiant et nom affiché seulement) et le réglage de chacun
 * (nom affiché, refus d'être proposé). Un membre sans nom affiché, ou qui a refusé, n'apparaît jamais.
 */
class GroupMemberController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/group/members', name: 'api_group_members', methods: ['GET'])]
    public function members(Request $request, GroupMemberRepository $members, RateLimiterFactoryInterface $groupMembersLimiter): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if ($refused = $this->limited($groupMembersLimiter, $user->getId())) {
            return $refused;
        }

        $q = $request->query->get('q', '');

        return $this->json(['items' => $members->search($user->getId(), \is_string($q) ? mb_substr($q, 0, 40) : '')]);
    }

    #[Route('/api/user/group-profile', name: 'api_user_group_profile_get', methods: ['GET'])]
    public function profile(GroupMemberRepository $members): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        return $this->json($members->profile($user->getId()));
    }

    #[Route('/api/user/group-profile', name: 'api_user_group_profile_put', methods: ['PUT'])]
    public function save(Request $request, GroupMemberRepository $members, RateLimiterFactoryInterface $groupMembersLimiter): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if ($refused = $this->limited($groupMembersLimiter, $user->getId())) {
            return $refused;
        }

        $payload = json_decode($request->getContent(), true);
        $refusedListing = \is_array($payload) ? ($payload['refused'] ?? false) : false;
        if (!\is_bool($refusedListing)) {
            return $this->json(['error' => 'Réglage invalide.'], 422);
        }

        $members->saveRefused($user->getId(), $refusedListing);

        return $this->json($members->profile($user->getId()));
    }

    #[Route('/api/user/display-name', name: 'api_user_display_name_put', methods: ['PUT'])]
    public function saveName(Request $request, GroupMemberRepository $members, RateLimiterFactoryInterface $groupMembersLimiter): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if ($refused = $this->limited($groupMembersLimiter, $user->getId())) {
            return $refused;
        }

        $payload = json_decode($request->getContent(), true);
        $name = ExplainerController::cleanName(\is_array($payload) ? ($payload['displayName'] ?? null) : null);
        if (null === $name) {
            return $this->json(['error' => \sprintf('Le nom affiché doit compter de %d à %d caractères, sans adresse e-mail ni lien.', ExplainerController::NAME_MIN, ExplainerController::NAME_MAX)], 422);
        }

        $members->saveDisplayName($user->getId(), $name);

        return $this->json(['displayName' => $name]);
    }

    private function limited(RateLimiterFactoryInterface $factory, int $userId): ?JsonResponse
    {
        $limit = $factory->create((string) $userId)->consume();
        if ($limit->isAccepted()) {
            return null;
        }

        return $this->json(
            ['error' => 'Trop de demandes en peu de temps. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
        );
    }
}
