<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ExplainerRepository;
use App\Repository\GameRepository;
use App\Repository\WishSharingRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F33 : « À emmener », les jeux de MA ludothèque que d'autres membres (qui partagent leurs envies, F32) aimeraient jouer.
 * Lecture seule, aucun appel externe, aucun endpoint par membre ni par jeu hors ludothèque de l'appelant.
 */
class ToBringController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/user/to-bring', name: 'api_user_to_bring', methods: ['GET'])]
    public function list(WishSharingRepository $sharing, ExplainerRepository $explainers, GameRepository $games): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $rows = $sharing->toBring($user, $explainers->activeCondition());
        $byId = [];
        if ([] !== $rows) {
            foreach ($games->findBy(['id' => array_column($rows, 'gameId')]) as $game) {
                $byId[$game->getId()] = $game;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if (isset($byId[$row['gameId']])) {
                $out[] = ['game' => $byId[$row['gameId']], 'wishers' => ['names' => $row['names'], 'others' => $row['others']]];
            }
        }

        return $this->json($out);
    }
}
