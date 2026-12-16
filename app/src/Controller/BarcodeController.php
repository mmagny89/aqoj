<?php

declare(strict_types=1);

namespace App\Controller;

use App\Barcode\Barcode;
use App\Entity\Game;
use App\Entity\User;
use App\Repository\BarcodeRepository;
use App\Repository\GameRepository;
use App\Repository\UserGameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** F26 : lecture d'un code-barres par un membre et proposition d'un jeu pour un code inconnu. Aucun appel à BGG. */
#[Route('/api/barcodes/{code}', requirements: ['code' => '[^/]+'])]
class BarcodeController extends AbstractController
{
    private const INVALID = 'Ce code-barres n’est pas valide : vérifiez les chiffres saisis.';

    public function __construct(
        private readonly BarcodeRepository $barcodes,
        private readonly GameRepository $games,
        private readonly UserGameRepository $userGames,
    ) {
    }

    #[Route('', name: 'barcode_show', methods: ['GET'])]
    public function show(string $code): JsonResponse
    {
        $normalized = Barcode::normalize($code);
        if (null === $normalized) {
            return $this->json(['error' => self::INVALID], 422);
        }

        $game = $this->linkedGame($normalized);
        if (null === $game) {
            return $this->json(['error' => 'Boîte inconnue.', 'barcode' => $normalized], 404);
        }

        return $this->json(['barcode' => $normalized, 'game' => $this->card($game)]);
    }

    #[Route('/proposals', name: 'barcode_propose', methods: ['POST'])]
    public function propose(string $code, Request $request, RateLimiterFactoryInterface $barcodeProposalLimiter): Response
    {
        $normalized = Barcode::normalize($code);
        if (null === $normalized) {
            return $this->json(['error' => self::INVALID], 422);
        }
        $gameId = $request->toArray()['gameId'] ?? null;
        $game = \is_int($gameId) && $gameId > 0 && $gameId <= 2147483647 ? $this->games->find($gameId) : null;
        if (null === $game) {
            return $this->json(['error' => 'Jeu introuvable.'], 422);
        }

        $linked = $this->linkedGame($normalized);
        if (null !== $linked) {
            return $this->json(['error' => 'Ce code vient d’être validé.', 'game' => $this->card($linked)], 409);
        }
        // Déjà proposée : ni doublon, ni décompte.
        if ($this->barcodes->hasProposal($normalized, $gameId)) {
            return new Response(status: 204);
        }

        /** @var User $user */
        $user = $this->getUser();
        // Même compteur que l'import MyLudo (F25).
        if (!$barcodeProposalLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            return $this->json(['error' => 'Vous avez atteint le nombre de codes proposés pour aujourd’hui : celui-ci n’a pas été enregistré.'], 429);
        }
        $this->barcodes->propose($normalized, $gameId, $user->getId());

        return new Response(status: 204);
    }

    private function linkedGame(string $code): ?Game
    {
        $gameId = $this->barcodes->linkedGames([$code])[$code] ?? null;

        return null === $gameId ? null : $this->games->find($gameId);
    }

    /** @return array{id: int, name: string, yearPublished: ?int, imageUrl: ?string, isExpansion: bool, owned: bool} */
    private function card(Game $game): array
    {
        /** @var User $user */
        $user = $this->getUser();

        return [
            'id' => (int) $game->getId(),
            'name' => $game->getName(),
            'yearPublished' => $game->getYearPublished(),
            'imageUrl' => $game->getEditionFrImageUrl() ?? $game->getImageUrl(),
            'isExpansion' => $game->isExpansion(),
            // F28 : le scan en série signale un jeu déjà possédé.
            'owned' => isset($this->userGames->getOwnedGameIds($user)[$game->getId()]),
        ];
    }
}
