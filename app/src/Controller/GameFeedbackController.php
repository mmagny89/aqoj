<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\GameRepository;
use App\Repository\UserGameRepository;
use App\Service\ProfileCache;
use App\Service\RecommendationService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Retour du joueur sur une proposition :
 *   - `not_interested`, `played_meh` : le jeu n'est plus proposé ; « bof » pèse aussi contre ses mécaniques ;
 *   - `played_liked` : le jeu reste proposé, et ses mécaniques comptent parmi les goûts ;
 *   - `want_to_play` : le jeu reste proposé, et ses mécaniques comptent parmi les goûts.
 * Un retour `source = 'auto'` est déduit en base des parties et des notes (`game_feedback_sync_auto`) : il coche le bouton
 * mais n'écarte rien ; le choix du joueur (`source = 'user'`) l'emporte toujours.
 */
class GameFeedbackController extends AbstractController
{
    use CurrentUser;
    use TooManyRequests;

    public const VERDICTS = ['not_interested', 'played_meh', 'want_to_play', 'played_liked'];

    #[Route('/api/games/{id}/feedback', name: 'api_game_feedback_put', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function put(int $id, Request $request, Connection $connection, ProfileCache $profileCache, RateLimiterFactoryInterface $feedbackWriteLimiter): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $feedbackWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyRequests($limit, 'Trop de retours enregistrés en peu de temps. Réessayez dans quelques minutes.');
        }

        $data = json_decode($request->getContent(), true);
        $verdict = \is_array($data) ? ($data['verdict'] ?? null) : null;
        if (!\is_string($verdict) || !\in_array($verdict, self::VERDICTS, true)) {
            return $this->json(['error' => 'Retour inconnu.'], 400);
        }

        if (false === $connection->fetchOne('SELECT 1 FROM game WHERE id = ?', [$id])) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $connection->executeStatement(
            "INSERT INTO game_feedback (user_id, game_id, verdict) VALUES (?, ?, ?)
             ON CONFLICT (user_id, game_id) DO UPDATE SET verdict = EXCLUDED.verdict, created_at = NOW(), source = 'user'",
            [$user->getId(), $id, $verdict],
        );
        $profileCache->forget((int) $user->getId());

        return $this->json(['gameId' => $id, 'verdict' => $verdict]);
    }

    /** Les jeux que le joueur aimerait jouer, le dernier ajouté d'abord. Une partie enregistrée sur un jeu le retire (déclencheur SQL). */
    #[Route('/api/user/wishlist', name: 'api_user_wishlist', methods: ['GET'])]
    public function wishlist(Connection $connection, GameRepository $games, RecommendationService $recommendations): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $ids = array_map('intval', $connection->fetchFirstColumn(
            "SELECT game_id FROM game_feedback WHERE user_id = ? AND verdict = 'want_to_play' ORDER BY created_at DESC, game_id LIMIT 60",
            [$user->getId()],
        ));
        if ([] === $ids) {
            return $this->json([]);
        }

        $byId = [];
        foreach ($games->findBy(['id' => $ids]) as $game) {
            $byId[$game->getId()] = $game;
        }

        $why = $recommendations->explainer($user);
        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = ['game' => $byId[$id], 'reason' => '', 'why' => $why($byId[$id]), 'feedback' => 'want_to_play'];
            }
        }

        return $this->json($out);
    }

    /**
     * Tous les votes du joueur (dernier d'abord), pour les revoir, les changer ou les annuler depuis « Mon compte ».
     * `source` dit si le vote vient d'un clic (`user`) ou des parties et des notes (`auto`).
     */
    #[Route('/api/user/feedback', name: 'api_user_feedback', methods: ['GET'])]
    public function history(Request $request, Connection $connection, GameRepository $games): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        // Pagination par 50 ; `verdict` filtre. `counts` donne le décompte de chaque verdict (les pastilles de filtre).
        $verdict = $request->query->getString('verdict');
        $verdict = \in_array($verdict, self::VERDICTS, true) ? $verdict : null;
        $limit = max(1, min(100, $request->query->getInt('limit', 50)));
        $offset = max(0, $request->query->getInt('offset', 0));

        $counts = array_fill_keys(self::VERDICTS, 0);
        foreach ($connection->fetchAllKeyValue('SELECT verdict, COUNT(*) FROM game_feedback WHERE user_id = ? GROUP BY verdict', [$user->getId()]) as $v => $n) {
            $counts[$v] = (int) $n;
        }
        $total = null === $verdict ? array_sum($counts) : $counts[$verdict] ?? 0;

        $rows = $connection->fetchAllAssociative(
            'SELECT game_id, verdict, source, created_at FROM game_feedback WHERE user_id = ?'.(null === $verdict ? '' : ' AND verdict = ?').' ORDER BY created_at DESC, game_id LIMIT ? OFFSET ?',
            [...[$user->getId()], ...(null === $verdict ? [] : [$verdict]), $limit, $offset],
        );
        if ([] === $rows) {
            return $this->json(['items' => [], 'total' => $total, 'counts' => $counts]);
        }

        $byId = [];
        foreach ($games->findBy(['id' => array_map(static fn (array $r): int => (int) $r['game_id'], $rows)]) as $game) {
            $byId[$game->getId()] = $game;
        }

        $out = [];
        foreach ($rows as $row) {
            $game = $byId[(int) $row['game_id']] ?? null;
            if ($game) {
                $out[] = ['game' => $game, 'verdict' => $row['verdict'], 'source' => $row['source'], 'votedAt' => $row['created_at']];
            }
        }

        return $this->json(['items' => $out, 'total' => $total, 'counts' => $counts]);
    }

    /**
     * L'état du joueur sur tous ses jeux, chargé une fois par l'interface pour que chaque carte de jeu, sur toutes
     * les listes, montre la même chose : identifiants possédés, retour courant par jeu (clic ou déduit) et jeux que
     * l'asso conseille en ce moment (le même conseil pour tous, F22).
     */
    #[Route('/api/user/game-states', name: 'api_user_game_states', methods: ['GET'])]
    public function states(Connection $connection): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $owned = array_map('intval', $connection->fetchFirstColumn(
            'SELECT game_id FROM user_game WHERE user_id = ? ORDER BY game_id',
            [$user->getId()],
        ));
        $verdicts = [];
        foreach ($connection->fetchAllAssociative('SELECT game_id, verdict FROM game_feedback WHERE user_id = ?', [$user->getId()]) as $row) {
            $verdicts[(string) $row['game_id']] = $row['verdict'];
        }

        $recommended = array_map('intval', $connection->fetchFirstColumn(
            'SELECT DISTINCT game_id FROM association_recommendation WHERE recipient_id IS NULL AND expires_at > NOW() ORDER BY game_id',
        ));

        // Notes : celles du membre (effectives) et la moyenne de l'asso par jeu, pour les pastilles des cartes.
        $ratings = [];
        foreach ($connection->fetchAllAssociative('SELECT game_id, rating::double precision AS rating FROM user_game_rating_effective WHERE user_id = ?', [$user->getId()]) as $row) {
            $ratings[(string) $row['game_id']] = (float) $row['rating'];
        }
        $platform = [];
        foreach ($connection->fetchAllAssociative('SELECT game_id, ROUND(AVG(rating), 1)::double precision AS average, COUNT(*) AS n FROM user_game_rating_effective GROUP BY game_id HAVING COUNT(*) >= '.UserGameRepository::PLATFORM_RATING_MIN_VOTES) as $row) {
            $platform[(string) $row['game_id']] = ['average' => (float) $row['average'], 'count' => (int) $row['n']];
        }

        return $this->json(['owned' => $owned, 'verdicts' => $verdicts, 'recommended' => $recommended, 'ratings' => (object) $ratings, 'platform' => (object) $platform]);
    }

    /** Annule le retour : le jeu peut de nouveau être proposé. Sans effet s'il n'y en avait pas. */
    #[Route('/api/games/{id}/feedback', name: 'api_game_feedback_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id, Connection $connection, ProfileCache $profileCache, RateLimiterFactoryInterface $feedbackWriteLimiter): Response|JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $feedbackWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyRequests($limit, 'Trop de retours enregistrés en peu de temps. Réessayez dans quelques minutes.');
        }

        $connection->executeStatement('DELETE FROM game_feedback WHERE user_id = ? AND game_id = ?', [$user->getId(), $id]);
        $profileCache->forget((int) $user->getId());

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
