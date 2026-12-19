<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\BarcodeRepository;
use App\Repository\GameRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** F27 : modération des codes-barres proposés et correction des liens validés. */
#[IsGranted('ROLE_ANIMATOR')]
#[Route('/api/admin/barcodes')]
class AdminBarcodesController extends AbstractController
{
    private const GONE = 'Cette proposition a déjà été traitée.';

    public function __construct(private readonly BarcodeRepository $barcodes)
    {
    }

    #[Route('', name: 'admin_barcodes_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $items = array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'code' => $row['code'],
            'createdAt' => (new \DateTimeImmutable($row['created_at']))->format(\DATE_ATOM),
            'author' => $row['author'],
            'game' => self::game($row['game_id'], $row['game_name'], $row['game_year']),
            'current' => null === $row['current_id'] ? null : self::game($row['current_id'], $row['current_name'], $row['current_year']),
        ], $this->barcodes->proposals(max(0, $request->query->getInt('offset'))));

        return $this->json(['items' => $items, 'total' => $this->barcodes->pendingCount(), 'pageSize' => BarcodeRepository::PAGE_SIZE]);
    }

    #[Route('/proposals/{id}/approve', name: 'admin_barcodes_approve', requirements: ['id' => '\d{1,9}'], methods: ['POST'])]
    public function approve(int $id, Request $request): JsonResponse
    {
        $body = '' === $request->getContent() ? [] : $request->toArray();
        $replace = true === ($body['replace'] ?? false);
        $add = true === ($body['add'] ?? false);

        return match ($this->barcodes->approve($id, $replace, $add)) {
            BarcodeRepository::APPROVED => $this->json(['ok' => true]),
            BarcodeRepository::CONFLICT => $this->json(['error' => 'Ce code est déjà lié à un autre jeu : choisissez d’ajouter ce jeu (deux boîtes, un même code) ou de remplacer.'], 409),
            BarcodeRepository::GONE => $this->json(['error' => self::GONE], 404),
        };
    }

    #[Route('/proposals/{id}', name: 'admin_barcodes_reject', requirements: ['id' => '\d{1,9}'], methods: ['DELETE'])]
    public function reject(int $id): Response
    {
        return $this->barcodes->reject($id) ? new Response(status: 204) : $this->json(['error' => self::GONE], 404);
    }

    #[Route('/links', name: 'admin_barcodes_links', methods: ['GET'])]
    public function links(Request $request): JsonResponse
    {
        $query = trim($request->query->getString('q'));
        $found = '' === $query ? ['items' => [], 'total' => 0] : $this->barcodes->searchLinks($query, max(0, $request->query->getInt('offset')));
        $items = array_map(static fn (array $row) => [
            'code' => $row['code'],
            'source' => $row['source'],
            'game' => self::game($row['game_id'], $row['game_name'], $row['game_year']),
        ], $found['items']);

        return $this->json(['items' => $items, 'total' => $found['total'], 'pageSize' => BarcodeRepository::PAGE_SIZE]);
    }

    #[Route('/links/{code}', name: 'admin_barcodes_relink', requirements: ['code' => '\d+'], methods: ['PUT'])]
    public function relink(string $code, Request $request, GameRepository $games): JsonResponse
    {
        $body = $request->toArray();
        $gameId = $body['gameId'] ?? null;
        $from = $body['from'] ?? null;
        if (!\is_int($gameId) || $gameId < 1 || (null !== $from && (!\is_int($from) || $from < 1))) {
            return $this->json(['error' => 'gameId requis.'], 422);
        }
        if (null === $games->find($gameId) || !$this->barcodes->relink($code, $gameId, $from)) {
            return $this->json(['error' => 'Lien ou jeu introuvable.'], 404);
        }

        return $this->json(['ok' => true]);
    }

    #[Route('/links/{code}', name: 'admin_barcodes_unlink', requirements: ['code' => '\d+'], methods: ['DELETE'])]
    public function unlink(string $code, Request $request): Response
    {
        // `?gameId=` ne retire que le lien de ce jeu ; sans lui, tous les jeux du code.
        $gameId = $request->query->has('gameId') ? $request->query->getInt('gameId') : null;

        return $this->barcodes->unlink($code, $gameId) ? new Response(status: 204) : $this->json(['error' => 'Lien introuvable.'], 404);
    }

    /** @return array{id: int, name: string, year: ?int} */
    private static function game(int|string $id, string $name, int|string|null $year): array
    {
        return ['id' => (int) $id, 'name' => $name, 'year' => null === $year ? null : (int) $year];
    }
}
