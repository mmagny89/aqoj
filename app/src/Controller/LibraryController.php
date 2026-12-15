<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\GameRepository;
use App\Repository\UserGameRepository;
use App\Service\UserPreferenceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Je l'ai » / « Je ne l'ai plus » : le membre déclare lui-même ce qu'il possède, sans BGG ni MyLudo.
 * Aucun appel BGG ici ; l'écriture ne touche que la ludothèque de l'appelant.
 */
class LibraryController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/library/{gameId<\d+>}', name: 'api_library_add', methods: ['PUT'])]
    public function add(
        int $gameId,
        Request $request,
        GameRepository $games,
        UserGameRepository $userGames,
        UserPreferenceService $prefService,
        RateLimiterFactoryInterface $libraryWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $libraryWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyWrites($limit->getRetryAfter()->getTimestamp());
        }
        if (null === $games->find($gameId)) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $created = $userGames->addManual($user, $gameId);
        $prefService->recompute($user);

        return $this->json(['gameId' => $gameId, 'owned' => true], $created ? 201 : 200);
    }

    #[Route('/api/library/{gameId<\d+>}', name: 'api_library_remove', methods: ['DELETE'])]
    public function remove(
        int $gameId,
        GameRepository $games,
        UserGameRepository $userGames,
        UserPreferenceService $prefService,
        RateLimiterFactoryInterface $libraryWriteLimiter,
    ): Response {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $libraryWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyWrites($limit->getRetryAfter()->getTimestamp());
        }
        if (null === $games->find($gameId)) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $userGames->remove($user, $gameId);
        $prefService->recompute($user);

        return new Response(null, 204);
    }

    private function tooManyWrites(int $retryAt): JsonResponse
    {
        return $this->json(
            ['error' => 'Trop de modifications de ta ludothèque en peu de temps. Réessaie dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $retryAt - time())],
        );
    }
}
