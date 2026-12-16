<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ExplainerRepository;
use App\Repository\GameRepository;
use App\Repository\UserGameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F18 : « Je veux bien expliquer ce jeu ». Opt-in par jeu, réservé aux possesseurs ; le nom affiché est saisi par le membre.
 * La lecture des volontaires est dans `GameController::detail` ; aucune liste globale ni par membre.
 */
class ExplainerController extends AbstractController
{
    use CurrentUser;

    public const NAME_MIN = 2;
    public const NAME_MAX = 30;

    #[Route('/api/games/{id<\d+>}/explain', name: 'api_game_explain_put', methods: ['PUT'])]
    public function put(
        int $id,
        Request $request,
        GameRepository $games,
        UserGameRepository $userGames,
        ExplainerRepository $explainers,
        RateLimiterFactoryInterface $explainWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if (null !== ($tooMany = $this->consume($explainWriteLimiter, $user->getId()))) {
            return $tooMany;
        }
        if (null === $games->find($id)) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }
        if (!isset($userGames->getOwnedGameIds($user)[$id])) {
            return $this->json(['error' => 'Vous ne pouvez proposer d\'expliquer qu\'un jeu de votre ludothèque.'], 403);
        }

        $payload = json_decode($request->getContent(), true);
        $name = self::cleanName(\is_array($payload) ? ($payload['displayName'] ?? null) : null);
        if (null === $name) {
            return $this->json(['error' => \sprintf('Le nom affiché doit compter de %d à %d caractères, sans adresse e-mail ni lien.', self::NAME_MIN, self::NAME_MAX)], 422);
        }

        $created = $explainers->volunteer($user, $id, $name);

        return $this->json(['gameId' => $id, 'volunteer' => true, 'displayName' => $name], $created ? 201 : 200);
    }

    #[Route('/api/games/{id<\d+>}/explain', name: 'api_game_explain_delete', methods: ['DELETE'])]
    public function delete(
        int $id,
        ExplainerRepository $explainers,
        RateLimiterFactoryInterface $explainWriteLimiter,
    ): Response {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if (null !== ($tooMany = $this->consume($explainWriteLimiter, $user->getId()))) {
            return $tooMany;
        }

        $explainers->withdraw($user, $id);

        return new Response(null, 204);
    }

    /**
     * Nom nettoyé, ou null s'il est refusé : texte de 2 à 30 caractères, sans octet NUL, sans adresse e-mail ni lien.
     * Les autres caractères de contrôle deviennent des espaces, puis les espaces se réduisent.
     */
    public static function cleanName(mixed $raw): ?string
    {
        if (!\is_string($raw) || str_contains($raw, "\0") || !mb_check_encoding($raw, 'UTF-8')) {
            return null;
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\p{Cc}\p{Cf}]/u', ' ', $raw)));
        $length = mb_strlen($name);
        if ($length < self::NAME_MIN || $length > self::NAME_MAX) {
            return null;
        }
        if (preg_match('~@|://|\bwww\.|[\p{L}\d-]\.(com|fr|net|org|io|be|ch|eu|app|info|xyz|me|co|dev)\b~iu', $name)) {
            return null;
        }

        return $name;
    }

    private function consume(RateLimiterFactoryInterface $limiter, int|string|null $key): ?JsonResponse
    {
        $limit = $limiter->create((string) $key)->consume();
        if ($limit->isAccepted()) {
            return null;
        }

        return $this->json(
            ['error' => 'Trop de modifications en peu de temps. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
        );
    }
}
