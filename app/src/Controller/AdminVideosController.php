<?php

declare(strict_types=1);

namespace App\Controller;

use App\Video\VideoCuration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** F17 : file d'arbitrage des vidéos de règles. */
#[IsGranted('ROLE_ANIMATOR')]
#[Route('/api/admin/videos')]
class AdminVideosController extends AbstractController
{
    public function __construct(private readonly VideoCuration $curation)
    {
    }

    #[Route('', name: 'admin_videos_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        return $this->json($this->curation->queue(
            (string) $request->query->get('q', ''),
            (string) $request->query->get('tab', 'pending'),
            $request->query->getInt('offset'),
        ));
    }

    #[Route('/{id}/attach', name: 'admin_videos_attach', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function attach(int $id, Request $request): JsonResponse
    {
        $body = $request->toArray();
        $gameId = $body['gameId'] ?? null;
        if (!\is_int($gameId) || $gameId < 1) {
            return $this->json(['error' => 'gameId requis.'], 422);
        }

        $result = $this->curation->attach($id, $gameId, true === ($body['replace'] ?? false));

        return match ($result['status']) {
            VideoCuration::OK => $this->json(['ok' => true]),
            VideoCuration::UNAVAILABLE => $this->json(['error' => 'Cette vidéo n\'est plus disponible.'], 422),
            VideoCuration::CONFLICT => $this->json(['error' => 'Ce jeu a déjà une vidéo : confirmez le remplacement.', 'current' => $result['current']], 409),
            default => $this->json(['error' => 'Vidéo ou jeu introuvable.'], 404),
        };
    }

    #[Route('/{id}/ignore', name: 'admin_videos_ignore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function ignore(int $id): JsonResponse
    {
        return $this->detachResponse($this->curation->detach($id, false));
    }

    #[Route('/{id}/detach', name: 'admin_videos_detach', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function detach(int $id, Request $request): JsonResponse
    {
        // `gameId` : ne retirer que ce jeu à une vidéo qui en sert plusieurs ; sans lui, la vidéo est détachée de tous.
        $gameId = '' === $request->getContent() ? null : ($request->toArray()['gameId'] ?? null);

        return $this->detachResponse($this->curation->detach($id, true, \is_int($gameId) && $gameId > 0 ? $gameId : null));
    }

    private function detachResponse(string $status): JsonResponse
    {
        return match ($status) {
            VideoCuration::OK => $this->json(['ok' => true]),
            VideoCuration::WRONG_STATE => $this->json(['error' => 'Cette vidéo n\'est pas dans l\'état attendu.'], 409),
            default => $this->json(['error' => 'Vidéo introuvable.'], 404),
        };
    }
}
