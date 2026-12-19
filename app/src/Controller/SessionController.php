<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\GameSession;
use App\Repository\GameRepository;
use App\Repository\GameSessionRepository;
use App\Service\UserPreferenceService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class SessionController extends AbstractController
{
    use CurrentUser;
    private const MAX_PLAYERS = 99;
    private const MAX_NOTE = 2000;

    /** Un entier (ou sa forme texte) qui tient dans une colonne `integer` : au-delà, PostgreSQL refuse et l'API répondrait 500. */
    private static function isWholeNumber(mixed $value): bool
    {
        if (\is_string($value) && 1 === preg_match('/^-?\d{1,10}$/', $value)) {
            $value = (int) $value;
        }

        return \is_int($value) && abs($value) <= 2147483647;
    }

    /** Un nombre JSON (jamais une chaîne ni un booléen) de 1 à 10, par demi-point : la règle de la note d'un jeu (F29). */
    private static function isHalfPointRating(mixed $value): bool
    {
        if (!\is_int($value) && !\is_float($value)) {
            return false;
        }
        $value = (float) $value;

        return $value >= 1.0 && $value <= 10.0 && 0.0 === fmod($value * 2, 1.0);
    }

    #[Route('/api/sessions', name: 'api_sessions_list', methods: ['GET'])]
    public function list(
        Request $request,
        GameSessionRepository $repository,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $limit = max(1, min(200, $request->query->getInt('limit', 50)));
        $offset = max(0, $request->query->getInt('offset'));

        return $this->json($repository->findByUser($user, $limit, $offset, $this->filters($request)));
    }

    /** Le bilan de toutes les parties (nombre, jeux différents, aimées), indépendant de la page affichée. */
    #[Route('/api/sessions/summary', name: 'api_sessions_summary', methods: ['GET'])]
    public function summary(Request $request, GameSessionRepository $repository): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        return $this->json($repository->summaryForUser($user, $this->filters($request)));
    }

    /** Statistiques par jeu, par nombre de joueurs et par année, avec les mêmes filtres que la liste. */
    #[Route('/api/sessions/stats', name: 'api_sessions_stats', methods: ['GET'])]
    public function stats(Request $request, GameSessionRepository $repository): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        return $this->json($repository->statsForUser($user, $this->filters($request)));
    }

    /** @return array{q: string, source: string, rating: string, players: int, year: int} */
    private function filters(Request $request): array
    {
        return [
            'q' => mb_substr(trim((string) $request->query->get('q', '')), 0, 100),
            'source' => (string) $request->query->get('source', ''),
            'rating' => (string) $request->query->get('rating', ''),
            'players' => $request->query->getInt('players'),
            'year' => $request->query->getInt('year'),
        ];
    }

    #[Route('/api/sessions', name: 'api_sessions_create', methods: ['POST'])]
    public function create(
        Request $request,
        GameRepository $gameRepository,
        EntityManagerInterface $em,
        UserPreferenceService $prefService,
        RateLimiterFactoryInterface $sessionWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $limit = $sessionWriteLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de parties enregistrées en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $gameId = $data['gameId'] ?? null;
        $playersCount = $data['playersCount'] ?? null;

        if (!$gameId || !$playersCount) {
            return $this->json(['error' => 'gameId et playersCount sont requis'], 400);
        }

        // Types et bornes : une valeur hors plage ou d'un autre type est refusée, jamais écrite ni source d'un 500.
        $rating = $data['rating'] ?? null;
        $gameRating = $data['gameRating'] ?? null;
        $note = $data['note'] ?? null;
        $context = $data['context'] ?? null;
        $invalid = match (true) {
            !self::isWholeNumber($gameId) => 'gameId doit être un entier.',
            !self::isWholeNumber($playersCount) || (int) $playersCount < 1 || (int) $playersCount > self::MAX_PLAYERS => 'playersCount doit être un entier de 1 à '.self::MAX_PLAYERS.'.',
            null !== $rating && (!self::isWholeNumber($rating) || (int) $rating < 1 || (int) $rating > 5) => 'rating doit être un entier de 1 à 5.',
            null !== $gameRating && !self::isHalfPointRating($gameRating) => 'gameRating doit être un nombre de 1 à 10, par demi-point.',
            null !== $note && (!\is_string($note) || mb_strlen($note) > self::MAX_NOTE) => 'note doit être un texte de '.self::MAX_NOTE.' caractères au plus.',
            null !== $context && (!\is_string($context) || mb_strlen($context) > 100) => 'context doit être un texte de 100 caractères au plus.',
            default => null,
        };
        if (null !== $invalid) {
            return $this->json(['error' => $invalid], 422);
        }

        $playedAt = null;
        if (isset($data['playedAt'])) {
            try {
                $playedAt = \is_string($data['playedAt']) ? new \DateTimeImmutable($data['playedAt']) : null;
            } catch (\Exception) {
                $playedAt = null;
            }
            // Une partie ne se joue pas dans le futur (un jour de marge pour les fuseaux horaires).
            if (null === $playedAt || $playedAt > new \DateTimeImmutable('+1 day')) {
                return $this->json(['error' => 'playedAt doit être une date valide, pas dans le futur.'], 422);
            }
        }

        $game = $gameRepository->find((int) $gameId);
        if (!$game) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $session = (new GameSession())
            ->setUser($user)
            ->setGame($game)
            ->setPlayersCount((int) $playersCount)
            ->setRating(null === $rating ? null : (int) $rating)
            ->setNote($note)
            ->setContext($context);
        if (null !== $playedAt) {
            $session->setPlayedAt($playedAt);
        }

        // Partie et note du jeu ensemble, ou aucune (F31). La note n'est écrite que si le jeu n'a pas de note effective
        // (saisie ou importée) : une note déjà là est ignorée sans erreur (course entre deux onglets), jamais écrasée.
        $rated = $em->wrapInTransaction(static function () use ($em, $session, $user, $game, $gameRating): bool {
            $em->persist($session);
            $em->flush();
            if (null === $gameRating) {
                return false;
            }

            return 1 === $em->getConnection()->executeStatement(
                'INSERT INTO game_rating (user_id, game_id, rating)
                 SELECT :u, :g, :r
                 WHERE NOT EXISTS (SELECT 1 FROM user_game_rating_effective WHERE user_id = :u AND game_id = :g)
                 ON CONFLICT (user_id, game_id) DO NOTHING',
                ['u' => $user->getId(), 'g' => $game->getId(), 'r' => (float) $gameRating],
            );
        });

        // Recalculer les préférences si la partie est aimée ou si le jeu vient d'être noté (signaux pertinents)
        if ($rated || 5 === $session->getRating()) {
            try {
                $prefService->recompute($user);
            } catch (\Throwable) { /* non bloquant */
            }
        }

        return $this->json($session, 201);
    }

    /** Supprime une partie saisie par le joueur connecté. Celle d'un autre joueur répond 404, comme une partie inexistante ; une partie importée de MyLudo, 403. */
    #[Route('/api/sessions/{id}', name: 'api_sessions_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(
        int $id,
        GameSessionRepository $repository,
        EntityManagerInterface $em,
        UserPreferenceService $prefService,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $session = $repository->find($id);
        if (null === $session || $session->getUser()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Partie introuvable.'], 404);
        }

        if ($session->isImported()) {
            return $this->json(['error' => 'Une partie importée de MyLudo ne se supprime pas ici.'], 403);
        }

        $liked = 5 === $session->getRating();
        $em->remove($session);
        $em->flush();

        // Une partie aimée comptait dans les styles de jeu : on les recalcule.
        if ($liked) {
            try {
                $prefService->recompute($user);
            } catch (\Throwable) { /* non bloquant */
            }
        }

        return new JsonResponse(null, 204);
    }
}
