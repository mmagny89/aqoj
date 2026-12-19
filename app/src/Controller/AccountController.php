<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\AccountMailer;
use App\Service\JwtService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Droits d'accès, de portabilité et d'effacement (RGPD) sur le compte du joueur connecté.
 * Protégé par `access_control` (`^/api/user`).
 */
class AccountController extends AbstractController
{
    #[Route('/api/user/export', name: 'api_user_export', methods: ['GET'])]
    public function export(Connection $connection): JsonResponse
    {
        $user = $this->currentUser();
        $id = $user->getId();

        $response = $this->json([
            'exportedAt' => (new \DateTimeImmutable())->format('c'),
            'account' => $user,
            'groupProfile' => $connection->fetchAssociative(
                'SELECT display_name AS "displayName", group_listing_refused AS "refused" FROM app_user WHERE id = ?',
                [$id],
            ) ?: null,
            'wishSharing' => $connection->fetchAssociative(
                'SELECT u.display_name AS "displayName", ws.created_at AS "createdAt" FROM wish_sharing ws JOIN app_user u ON u.id = ws.user_id WHERE ws.user_id = ?',
                [$id],
            ) ?: null,
            'collection' => $connection->fetchAllAssociative(
                'SELECT g.bgg_id AS "bggId", g.name, r.rating::float AS "rating"
                 FROM user_game ug JOIN game g ON g.id = ug.game_id
                 LEFT JOIN user_game_rating_effective r ON r.user_id = ug.user_id AND r.game_id = ug.game_id
                 WHERE ug.user_id = ? ORDER BY g.name',
                [$id],
            ),
            'ratings' => $connection->fetchAllAssociative(
                'SELECT g.bgg_id AS "bggId", g.name, gr.rating::float AS "rating", gr.created_at AS "createdAt", gr.updated_at AS "updatedAt"
                 FROM game_rating gr JOIN game g ON g.id = gr.game_id
                 WHERE gr.user_id = ? ORDER BY g.name',
                [$id],
            ),
            'sessions' => $connection->fetchAllAssociative(
                'SELECT g.bgg_id AS "bggId", g.name, s.players_count AS "playersCount", s.rating, s.note, s.played_at AS "playedAt", s.context
                 FROM game_session s JOIN game g ON g.id = s.game_id
                 WHERE s.user_id = ? ORDER BY s.played_at DESC',
                [$id],
            ),
            'feedback' => $connection->fetchAllAssociative(
                'SELECT g.bgg_id AS "bggId", g.name, f.verdict, f.source, f.created_at AS "createdAt"
                 FROM game_feedback f JOIN game g ON g.id = f.game_id
                 WHERE f.user_id = ? ORDER BY f.created_at DESC',
                [$id],
            ),
            'barcodeProposals' => $connection->fetchAllAssociative(
                'SELECT p.code, g.bgg_id AS "bggId", g.name, p.created_at AS "createdAt"
                 FROM barcode_proposal p JOIN game g ON g.id = p.game_id
                 WHERE p.user_id = ? ORDER BY p.created_at DESC',
                [$id],
            ),
            'preferences' => $connection->fetchAssociative(
                'SELECT top_engines AS "topEngines", top_support AS "topSupport", ranked_families AS "rankedFamilies", top_categories AS "topCategories",
                        declared_families AS "declaredFamilies", table_players AS "tablePlayers", table_max_time AS "tableMaxTime"
                 FROM user_preference WHERE user_id = ?',
                [$id],
            ) ?: null,
        ]);
        $response->headers->set('Content-Disposition', 'attachment; filename="aqoj-mes-donnees.json"');

        return $response;
    }

    #[Route('/api/user/account', name: 'api_user_account_delete', methods: ['DELETE'])]
    public function delete(Request $request, Connection $connection, RateLimiterFactoryInterface $loginLimiter): JsonResponse
    {
        $user = $this->currentUser();

        // Même plafond que le changement de mot de passe (clé commune) : un jeton volé ne sert pas à deviner le mot de passe.
        $limit = $loginLimiter->create('mdp-'.$user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de tentatives. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $data = json_decode($request->getContent(), true);
        $password = \is_array($data) ? (string) ($data['password'] ?? '') : '';
        if (!password_verify($password, $user->getPasswordHash())) {
            return $this->json(['error' => 'Mot de passe incorrect.'], 403);
        }

        // Les parties jouées sont effacées avec le compte : la clé étrangère les conserverait sans propriétaire.
        // user_game et user_preference partent en cascade.
        $connection->transactional(static function (Connection $tx) use ($user): void {
            $tx->executeStatement('DELETE FROM game_session WHERE user_id = ?', [$user->getId()]);
            $tx->executeStatement('DELETE FROM app_user WHERE id = ?', [$user->getId()]);
        });

        return $this->json(['deleted' => true]);
    }

    /**
     * Fin de l'accueil de première connexion. Le nom affiché est le seul réglage obligatoire : les autres étapes
     * (visibilité, envies, goûts) ont leurs propres routes et des valeurs prudentes par défaut.
     */
    #[Route('/api/user/onboarding', name: 'api_user_onboarding', methods: ['POST'])]
    public function completeOnboarding(EntityManagerInterface $em): JsonResponse
    {
        $user = $this->currentUser();
        if (null === $user->getDisplayName()) {
            return $this->json(['error' => 'Choisissez d’abord un nom affiché.'], 422);
        }

        $user->markOnboarded();
        $em->flush();

        return $this->json(['user' => $user]);
    }

    /**
     * Changement de mot de passe : exige l'actuel (une session volée ne suffit pas à prendre le compte) et
     * révoque les autres sessions ; le jeton rendu garde celle-ci ouverte.
     */
    #[Route('/api/user/password', name: 'api_user_password', methods: ['PATCH'])]
    public function changePassword(
        Request $request,
        EntityManagerInterface $em,
        JwtService $jwt,
        AccountMailer $mailer,
        RateLimiterFactoryInterface $loginLimiter,
    ): JsonResponse {
        $user = $this->currentUser();

        $limit = $loginLimiter->create('mdp-'.$user->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(['error' => 'Trop de tentatives. Réessayez dans quelques minutes.'], 429);
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $current = (string) ($data['currentPassword'] ?? '');
        $new = (string) ($data['newPassword'] ?? '');

        if (!password_verify($current, $user->getPasswordHash())) {
            return $this->json(['error' => 'Mot de passe actuel incorrect.'], 403);
        }
        if (\strlen($new) < 8) {
            return $this->json(['error' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'], 422);
        }
        if ($new === $current) {
            return $this->json(['error' => "Le nouveau mot de passe doit différer de l'actuel."], 422);
        }

        $user->changePasswordHash(password_hash($new, \PASSWORD_BCRYPT, ['cost' => 12]));
        $em->flush();
        try {
            $mailer->sendPasswordChanged($user);
        } catch (\Throwable) {
        }

        return $this->json(['token' => $jwt->generateToken($user), 'user' => $user]);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        \assert($user instanceof User);

        return $user;
    }
}
