<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\AssociationRecommendationRepository;
use App\Repository\GameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * F22 : recommandation signée. Un animateur conseille un jeu à un membre (désigné par son e-mail) ou à tous.
 * La réponse est la même que l'e-mail corresponde ou non à un compte actif : pas d'énumération des membres.
 * Ni e-mail, ni mot, ni nom dans les journaux.
 */
#[IsGranted('ROLE_ANIMATOR')]
class AssociationRecommendationController extends AbstractController
{
    use CurrentUser;

    public const NOTE_MAX = 280;

    #[Route('/api/recommendations', name: 'api_recommendation_post', methods: ['POST'])]
    public function send(
        Request $request,
        GameRepository $games,
        AssociationRecommendationRepository $recommendations,
        RateLimiterFactoryInterface $recommendationSendLimiter,
    ): Response {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        $limit = $recommendationSendLimiter->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop d\'envois en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $payload = json_decode($request->getContent(), true);
        $payload = \is_array($payload) ? $payload : [];

        $gameId = $payload['gameId'] ?? null;
        if (!\is_int($gameId) || $gameId < 1) {
            return $this->json(['error' => 'Le champ « gameId » doit être un identifiant de jeu.'], 422);
        }
        $game = $games->find($gameId);
        if (null === $game) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }
        if ($game->isExpansion()) {
            return $this->json(['error' => 'Seul un jeu de base peut être conseillé.'], 422);
        }

        $recipient = $payload['recipient'] ?? null;
        $email = null;
        if (\is_array($recipient) && \is_string($recipient['email'] ?? null)) {
            $email = trim($recipient['email']);
            if (mb_strlen($email) > 254 || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                return $this->json(['error' => 'Adresse e-mail invalide.'], 422);
            }
        } elseif ('all' !== $recipient) {
            return $this->json(['error' => 'Le destinataire est une adresse e-mail ou « all ».'], 422);
        }

        $name = ExplainerController::cleanName($payload['authorName'] ?? null);
        if (null === $name) {
            return $this->json(['error' => \sprintf('La signature doit compter de %d à %d caractères, sans adresse e-mail ni lien.', ExplainerController::NAME_MIN, ExplainerController::NAME_MAX)], 422);
        }
        $note = self::cleanNote($payload['note'] ?? null);
        if (false === $note) {
            return $this->json(['error' => \sprintf('Le mot doit être un texte de %d caractères au plus.', self::NOTE_MAX)], 422);
        }

        $recipientId = null;
        if (null !== $email) {
            $recipientId = $recommendations->activeRecipientId($email);
            // Compte inconnu ou inactif, ou envoi à soi-même : même réponse, rien n'est écrit.
            if (null === $recipientId || $recipientId === $user->getId()) {
                return new Response(null, 204);
            }
        }
        $recommendations->send($gameId, $user, $recipientId, $name, $note);

        return new Response(null, 204);
    }

    /** Les envois non expirés de l'animateur (les siens seulement, administrateur compris), sans identité de destinataire. */
    #[Route('/api/recommendations/sent', name: 'api_recommendation_sent', methods: ['GET'])]
    public function sent(AssociationRecommendationRepository $recommendations): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        return $this->json([
            'items' => $recommendations->sentBy($user),
            'lastAuthorName' => $recommendations->lastAuthorName($user),
        ]);
    }

    #[Route('/api/recommendations/{id<\d+>}', name: 'api_recommendation_delete', methods: ['DELETE'])]
    public function delete(int $id, AssociationRecommendationRepository $recommendations): Response
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }
        if (!$recommendations->delete($id, $user, $user->isAdmin())) {
            return $this->json(['error' => 'Envoi introuvable'], 404);
        }

        return new Response(null, 204);
    }

    /**
     * Mot nettoyé (rogné, caractères de contrôle autres que le retour à la ligne remplacés), null si absent ou vide,
     * false s'il est refusé : pas du texte, octet NUL, UTF-8 invalide ou plus de 280 caractères.
     */
    public static function cleanNote(mixed $raw): string|false|null
    {
        if (null === $raw) {
            return null;
        }
        if (!\is_string($raw) || str_contains($raw, "\0") || !mb_check_encoding($raw, 'UTF-8')) {
            return false;
        }
        $note = trim((string) preg_replace('/[^\P{C}\n]/u', ' ', str_replace("\r\n", "\n", $raw)));
        if (mb_strlen($note) > self::NOTE_MAX) {
            return false;
        }

        return '' === $note ? null : $note;
    }
}
