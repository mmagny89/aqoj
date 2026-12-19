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

        $games = $this->linkedGames($normalized);
        if ([] === $games) {
            return $this->json(['error' => 'Boîte inconnue.', 'barcode' => $normalized], 404);
        }

        // `games` : un code peut porter plusieurs jeux (Behind et Behind: Purple) ; `game` = le premier, pour l'ancien format.
        return $this->json(['barcode' => $normalized, 'game' => $games[0], 'games' => $games]);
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

        // Un code déjà lié à d'autres jeux peut en recevoir un de plus (modération) ; seul un lien identique est refusé.
        $linked = $this->linkedGames($normalized);
        if ([] !== array_filter($linked, static fn (array $card): bool => $card['id'] === $gameId)) {
            return $this->json(['error' => 'Ce code vient d’être validé.', 'game' => $linked[0], 'games' => $linked], 409);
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

    /** @return list<array{id: int, name: string, yearPublished: ?int, imageUrl: ?string, isExpansion: bool, owned: bool}> */
    private function linkedGames(string $code): array
    {
        $cards = [];
        foreach ($this->barcodes->linkedGames([$code])[$code] ?? [] as $gameId) {
            $game = $this->games->find($gameId);
            if (null !== $game) {
                $cards[] = $this->card($game);
            }
        }

        return $cards;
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
