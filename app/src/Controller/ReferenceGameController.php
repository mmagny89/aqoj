<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ReferenceGameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * F19 : jeux repères, la douzaine de jeux connus qui sert de questionnaire de goûts.
 * Lecture ouverte à tout membre ; écriture réservée aux animateurs (administrateurs inclus).
 */
class ReferenceGameController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/reference-games', name: 'api_reference_games_get', methods: ['GET'])]
    public function list(ReferenceGameRepository $repository): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        return $this->json($repository->forUser($user));
    }

    /** Remplace toute la liste : 0 à 24 jeux de base, sans doublon, dans l'ordre reçu. */
    #[Route('/api/reference-games', name: 'api_reference_games_put', methods: ['PUT'])]
    #[IsGranted('ROLE_ANIMATOR')]
    public function replace(
        Request $request,
        ReferenceGameRepository $repository,
        RateLimiterFactoryInterface $referenceGamesWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        $limit = $referenceGamesWriteLimiter->create((string) $user?->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de modifications en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $payload = json_decode($request->getContent(), true);
        $ids = \is_array($payload) ? ($payload['gameIds'] ?? null) : null;
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $v): bool => !\is_int($v) || $v < 1)) {
            return $this->json(['error' => 'Le champ « gameIds » doit être une liste d\'identifiants de jeux.'], 422);
        }
        if (\count($ids) > ReferenceGameRepository::MAX) {
            return $this->json(['error' => 'Vingt-quatre jeux repères au plus.'], 422);
        }
        if (\count($ids) !== \count(array_unique($ids))) {
            return $this->json(['error' => 'Un jeu ne peut figurer qu\'une fois.'], 422);
        }
        if ([] !== $repository->invalidIds($ids)) {
            return $this->json(['error' => 'Seuls des jeux de base existants peuvent servir de repères.'], 422);
        }

        $repository->replace($ids);

        return $this->json(['gameIds' => $ids]);
    }
}
