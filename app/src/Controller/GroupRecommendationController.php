<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\GroupMemberRepository;
use App\Service\ActionVerbs;
use App\Service\AudienceFamilies;
use App\Service\ContextFilters;
use App\Service\GroupRecommendationService;
use App\Service\RecommendationService;
use Doctrine\ORM\EntityManagerInterface;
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
        GroupMemberRepository $groupMembers,
        EntityManagerInterface $em,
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
            return $this->refused('De 1 à 8 invités, chacun avec 0 à 6 jeux différents (0 = goûts inconnus) ou un membre.');
        }

        $players = $payload['players'] ?? 1 + \count($guests);
        $maxTime = $payload['maxTime'] ?? null;
        $scope = $payload['scope'] ?? 'library';
        if (!\is_int($players) || $players < 1 || $players > 99
            || (null !== $maxTime && (!\is_int($maxTime) || $maxTime < 1 || $maxTime > 1000))
            || !\in_array($scope, GroupRecommendationService::SCOPES, true)) {
            return $this->refused('Nombre de joueurs, durée ou périmètre invalide.');
        }

        // Un invité est décrit par ses jeux, ou c'est un membre proposable : son profil est calculé ici, jamais renvoyé.
        $memberIds = array_values(array_filter(array_map(static fn (array $g): ?int => $g['memberId'] ?? null, $guests)));
        if (\count($memberIds) !== \count(array_unique($memberIds))
            || \count($groupMembers->listedAmong($user->getId(), $memberIds)) !== \count($memberIds)) {
            return $this->refused('Ce membre ne peut pas être choisi comme invité.');
        }

        $gameProfiles = $group->guestProfiles(array_map(static fn (array $g): array => $g['gameIds'] ?? [], $guests));
        if (null === $gameProfiles) {
            return $this->refused('Seuls des jeux de base existants peuvent décrire un invité.');
        }
        $profiles = [];
        foreach ($guests as $i => $guest) {
            $member = isset($guest['memberId']) ? $em->find(User::class, $guest['memberId']) : null;
            $profiles[] = $member instanceof User ? $recommendations->memberProfile($member) : $gameProfiles[$i];
        }

        // Mêmes réglages que « À quoi on joue » (poids, âge, mode, joué, genres, verbes, univers) ; une valeur invalide est ignorée.
        $filters = \is_array($payload['filters'] ?? null) ? $payload['filters'] : [];
        $context = ContextFilters::fromArray($filters, $players, $maxTime);
        $familyKeys = $this->keys($filters['families'] ?? null, static fn (string $k): bool => AudienceFamilies::isKey($k) || ActionVerbs::isVerb($k));
        $categoryKeys = $this->keys($filters['categories'] ?? null, static fn (string $k): bool => '' !== $k && mb_strlen($k) <= 80);

        $feedback = $recommendations->feedbackMap($user);

        $withFeedback = static fn (array $list): array => array_map(
            static fn (array $item): array => $item + ['feedback' => $feedback[$item['game']->getId()] ?? null],
            $list,
        );
        $bases = $group->recommend($user, $profiles, $players, $maxTime, $scope, context: $context, familyKeys: $familyKeys, categoryKeys: $categoryKeys);
        $expansions = $group->recommend($user, $profiles, $players, $maxTime, $scope, expansions: true, context: $context, familyKeys: $familyKeys, categoryKeys: $categoryKeys);

        // Jeux de base dans `items`, extensions dans `expansions` ; `totals` = candidats classés de chaque type.
        return $this->json([
            'items' => $withFeedback($bases['items']),
            'expansions' => $withFeedback($expansions['items']),
            'totals' => ['base' => $bases['total'], 'expansion' => $expansions['total']],
            'players' => $players,
        ]);
    }

    /**
     * @return list<array{gameIds?: list<int>, memberId?: int}>|null un invité = ses jeux (liste vide : goûts inconnus)
     *                                                               ou un membre de la plateforme ; null si la forme ne convient pas
     */
    private function guests(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || [] === $value || \count($value) > self::MAX_GUESTS) {
            return null;
        }

        $guests = [];
        foreach ($value as $guest) {
            if (\is_array($guest) && \array_key_exists('memberId', $guest)) {
                $id = $guest['memberId'];
                if (!\is_int($id) || $id < 1 || $id > self::MAX_ID || \array_key_exists('gameIds', $guest)) {
                    return null;
                }
                $guests[] = ['memberId' => $id];
                continue;
            }
            $ids = \is_array($guest) ? ($guest['gameIds'] ?? null) : null;
            if (!\is_array($ids) || !array_is_list($ids) || \count($ids) > self::MAX_GAMES_PER_GUEST
                || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1 || $id > self::MAX_ID)
                || \count($ids) !== \count(array_unique($ids))) {
                return null;
            }
            $guests[] = ['gameIds' => $ids];
        }

        return $guests;
    }

    /**
     * @param callable(string): bool $accepts
     *
     * @return list<string>
     */
    private function keys(mixed $value, callable $accepts): array
    {
        if (!\is_array($value)) {
            return [];
        }

        return \array_slice(array_values(array_unique(array_filter($value, static fn (mixed $k): bool => \is_string($k) && $accepts($k)))), 0, 60);
    }

    private function refused(string $message): JsonResponse
    {
        return $this->json(['error' => $message], 422);
    }
}
