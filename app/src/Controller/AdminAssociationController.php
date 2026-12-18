<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\AssociationGameRepository;
use App\Repository\GameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Ludothèque de l'association : lecture, ajout d'un jeu à la main (en plus des imports MyLudo et BGG) et retrait. */
#[IsGranted('ROLE_ADMIN')]
final class AdminAssociationController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/admin/association/games', name: 'api_admin_association_games', methods: ['GET'])]
    public function list(AssociationGameRepository $repository): JsonResponse
    {
        return $this->json(['count' => $repository->count(), 'games' => $repository->list()]);
    }

    #[Route('/api/admin/association/games/{id}', name: 'api_admin_association_game_add', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function add(int $id, AssociationGameRepository $repository, GameRepository $games): JsonResponse
    {
        if (null === $games->find($id)) {
            return $this->json(['error' => 'Jeu inconnu.'], 404);
        }
        $result = $repository->addMany([$id], $this->appUser());

        return $this->json(['added' => $result['added'] > 0]);
    }

    #[Route('/api/admin/association/games/{id}', name: 'api_admin_association_game_remove', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function remove(int $id, AssociationGameRepository $repository): JsonResponse
    {
        if (!$repository->remove($id)) {
            return $this->json(['error' => 'Ce jeu n\'est pas dans la ludothèque de l\'association.'], 404);
        }

        return $this->json(['removed' => $id]);
    }
}
