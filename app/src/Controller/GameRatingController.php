<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserGameRepository;
use App\Service\UserPreferenceService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Note d'un jeu par le membre (F29) : de 1 à 10 par demi-point, même sans posséder le jeu. La note saisie prime
 * sur la note importée (`user_game.bgg_user_rating`, jamais touchée ici) ; la règle est portée par la vue SQL
 * `user_game_rating_effective`. Aucun appel BGG. Une note n'est lisible que par son auteur.
 */
class GameRatingController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/games/{id}/rating', name: 'api_game_rating_put', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function put(
        int $id,
        Request $request,
        Connection $connection,
        UserPreferenceService $prefService,
        RateLimiterFactoryInterface $gameRatingWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $gameRatingWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyWrites($limit->getRetryAfter()->getTimestamp());
        }
        if (false === $connection->fetchOne('SELECT 1 FROM game WHERE id = ?', [$id])) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $rating = \is_array($data) ? ($data['rating'] ?? null) : null;
        // Un nombre JSON, jamais une chaîne ni un booléen ; de 1 à 10, par demi-point.
        if (!\is_int($rating) && !\is_float($rating)) {
            return $this->json(['error' => 'La note est un nombre de 1 à 10, par demi-point.'], 422);
        }
        $rating = (float) $rating;
        if ($rating < 1.0 || $rating > 10.0 || 0.0 !== fmod($rating * 2, 1.0)) {
            return $this->json(['error' => 'La note est un nombre de 1 à 10, par demi-point.'], 422);
        }

        $connection->executeStatement(
            'INSERT INTO game_rating (user_id, game_id, rating) VALUES (?, ?, ?)
             ON CONFLICT (user_id, game_id) DO UPDATE SET rating = EXCLUDED.rating, updated_at = NOW()',
            [$user->getId(), $id, $rating],
        );
        $prefService->recompute($user);

        return $this->json(['rating' => $rating, 'source' => 'member']);
    }

    #[Route('/api/games/{id}/rating', name: 'api_game_rating_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(
        int $id,
        Connection $connection,
        UserGameRepository $userGames,
        UserPreferenceService $prefService,
        RateLimiterFactoryInterface $gameRatingWriteLimiter,
    ): Response {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $gameRatingWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyWrites($limit->getRetryAfter()->getTimestamp());
        }
        if (false === $connection->fetchOne('SELECT 1 FROM game WHERE id = ?', [$id])) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $deleted = $connection->executeStatement('DELETE FROM game_rating WHERE user_id = ? AND game_id = ?', [$user->getId(), $id]);
        if (0 === $deleted) {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }
        $prefService->recompute($user);

        $state = $userGames->ratingState($user, $id);

        return $this->json(['rating' => $state['rating'], 'source' => $state['source']]);
    }

    private function tooManyWrites(int $retryAt): JsonResponse
    {
        return $this->json(
            ['error' => 'Trop de notes enregistrées en peu de temps. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $retryAt - time())],
        );
    }
}
