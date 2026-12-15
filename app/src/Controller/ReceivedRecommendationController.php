<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\AssociationRecommendationRepository;
use App\Repository\GameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F23 : recommandations signées reçues par le membre connecté. Jamais l'identifiant de l'auteur, ni la cible
 * (« à moi » ou « à tous »).
 */
class ReceivedRecommendationController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/user/recommendations', name: 'api_user_recommendations', methods: ['GET'])]
    public function list(AssociationRecommendationRepository $recommendations, GameRepository $games): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $rows = $recommendations->receivedBy($user);
        $byId = [];
        if ([] !== $rows) {
            foreach ($games->findBy(['id' => array_column($rows, 'gameId')]) as $game) {
                $byId[$game->getId()] = $game;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if (!isset($byId[$row['gameId']])) {
                continue;
            }
            $out[] = [
                'id' => $row['id'],
                'game' => $byId[$row['gameId']],
                'authorName' => $row['authorName'],
                'note' => $row['note'],
                'createdAt' => $row['createdAt'],
            ];
        }

        return $this->json($out);
    }

    #[Route('/api/user/recommendations/{id<\d+>}/dismiss', name: 'api_user_recommendation_dismiss', methods: ['PUT'])]
    public function dismiss(int $id, AssociationRecommendationRepository $recommendations, RateLimiterFactoryInterface $recommendationDismissLimiter): Response
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $recommendationDismissLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop d\'écartements en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }
        if (!$recommendations->dismiss($id, $user)) {
            return $this->json(['error' => 'Recommandation introuvable'], 404);
        }

        return new Response(null, 204);
    }
}
