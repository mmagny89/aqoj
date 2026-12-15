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

    /**
     * F09 : jeux à cocher pour construire sa ludothèque. Base de données seulement, jamais BGG.
     * Réponse : fiches de jeux de base (sans possession des autres membres), `owners` (nombre de membres, null sous le seuil),
     * `inAssociation`, jamais un nom ni un identifiant de membre.
     */
    #[Route('/api/library/suggestions', name: 'api_library_suggestions', methods: ['GET'])]
    public function suggestions(Request $request, GameRepository $games, UserGameRepository $userGames): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $page = max(1, $request->query->getInt('page', 1));
        $rows = $userGames->suggestions($user, $page);
        $hasMore = \count($rows) > UserGameRepository::SUGGESTION_PAGE_SIZE;
        $rows = \array_slice($rows, 0, UserGameRepository::SUGGESTION_PAGE_SIZE);

        $byId = [];
        foreach ($games->findBy(['id' => array_column($rows, 'id')]) as $game) {
            $byId[$game->getId()] = $game;
        }
        $items = [];
        foreach ($rows as $row) {
            if (!isset($byId[$row['id']])) {
                continue;
            }
            $items[] = [...$byId[$row['id']]->jsonSerialize(), 'owned' => false, 'inAssociation' => $row['inAssociation'], 'owners' => $row['owners']];
        }

        return $this->json([
            'items' => $items,
            'page' => $page,
            'hasMore' => $hasMore,
            'ownedCount' => $userGames->countOwned($user),
        ]);
    }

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
            ['error' => 'Trop de modifications de votre ludothèque en peu de temps. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $retryAt - time())],
        );
    }
}
