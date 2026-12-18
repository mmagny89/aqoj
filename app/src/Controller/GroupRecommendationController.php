<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\GroupRecommendationService;
use App\Service\RecommendationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F24 : des jeux pour les personnes présentes, décrites par quelques jeux qu'elles aiment. En `POST` pour que
 * rien n'apparaisse dans l'adresse ni les journaux d'accès ; le corps n'est ni stocké ni journalisé.
 */
class GroupRecommendationController extends AbstractController
{
    use CurrentUser;

    private const MAX_GUESTS = 8;
    private const MAX_GAMES_PER_GUEST = 6;
    private const MAX_ID = 2_147_483_647;

    #[Route('/api/games/group-recommendation', name: 'api_games_group_recommendation', methods: ['POST'])]
    public function recommend(
        Request $request,
        GroupRecommendationService $group,
        RecommendationService $recommendations,
        RateLimiterFactoryInterface $groupRecommendationLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $limit = $groupRecommendationLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de recherches en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $payload = json_decode($request->getContent(), true);
        $payload = \is_array($payload) ? $payload : [];

        $guests = $this->guests($payload['guests'] ?? null);
        if (null === $guests) {
            return $this->refused('De 1 à 8 invités, chacun avec 0 à 6 jeux différents (0 = goûts inconnus).');
        }

        $players = $payload['players'] ?? 1 + \count($guests);
        $maxTime = $payload['maxTime'] ?? null;
        $scope = $payload['scope'] ?? 'library';
        if (!\is_int($players) || $players < 1 || $players > 99
            || (null !== $maxTime && (!\is_int($maxTime) || $maxTime < 1 || $maxTime > 1000))
            || !\in_array($scope, ['library', 'discover'], true)) {
            return $this->refused('Nombre de joueurs, durée ou périmètre invalide.');
        }

        $profiles = $group->guestProfiles($guests);
        if (null === $profiles) {
            return $this->refused('Seuls des jeux de base existants peuvent décrire un invité.');
        }

        $feedback = $recommendations->feedbackMap($user);

        return $this->json([
            'items' => array_map(
                static fn (array $item): array => $item + ['feedback' => $feedback[$item['game']->getId()] ?? null],
                $group->recommend($user, $profiles, $players, $maxTime, 'library' === $scope),
            ),
            'players' => $players,
        ]);
    }

    /** @return list<list<int>>|null les jeux (liste vide = goûts inconnus) de chaque invité, null si la forme ne convient pas */
    private function guests(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || [] === $value || \count($value) > self::MAX_GUESTS) {
            return null;
        }

        $guests = [];
        foreach ($value as $guest) {
            $ids = \is_array($guest) ? ($guest['gameIds'] ?? null) : null;
            if (!\is_array($ids) || !array_is_list($ids) || \count($ids) > self::MAX_GAMES_PER_GUEST
                || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1 || $id > self::MAX_ID)
                || \count($ids) !== \count(array_unique($ids))) {
                return null;
            }
            $guests[] = $ids;
        }

        return $guests;
    }

    private function refused(string $message): JsonResponse
    {
        return $this->json(['error' => $message], 422);
    }
}
