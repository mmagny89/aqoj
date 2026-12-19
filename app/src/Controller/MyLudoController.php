<?php

declare(strict_types=1);

namespace App\Controller;

use App\Barcode\Barcode;
use App\Barcode\BarcodeImporter;
use App\MyLudo\CsvParser;
use App\MyLudo\LinkMemory;
use App\MyLudo\Matcher;
use App\Repository\AssociationGameRepository;
use App\Repository\UserGameRepository;
use App\Service\UserPreferenceService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Import de la ludothèque depuis l'export CSV de MyLudo, en deux temps : le fichier est d'abord analysé
 * (rien n'est écrit), puis le joueur confirme les rapprochements et seuls ceux-là entrent dans sa ludothèque.
 */
class MyLudoController extends AbstractController
{
    use CurrentUser;
    use TooManyRequests;

    private const MAX_CSV_BYTES = 3_000_000;
    private const MAX_ROWS = 3000;

    #[Route('/api/myludo/analyze', name: 'api_myludo_analyze', methods: ['POST'])]
    public function analyze(Request $request, CsvParser $parser, Matcher $matcher, LinkMemory $memory, RateLimiterFactoryInterface $myludoAnalyzeLimiter): JsonResponse
    {
        // Chaque analyse rapproche le fichier du catalogue entier : plafonné par membre, avant tout travail.
        $limit = $myludoAnalyzeLimiter->create((string) ($this->appUser()?->getId() ?? $request->getClientIp()))->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyRequests($limit, 'Trop d\'analyses en peu de temps. Réessayez dans quelques minutes.');
        }
        $body = json_decode($request->getContent(), true);
        $csv = \is_array($body) ? ($body['csv'] ?? null) : null;
        $target = \is_array($body) ? ($body['target'] ?? 'me') : 'me';
        if (!\in_array($target, ['me', 'association'], true)) {
            return $this->json(['error' => 'Destination inconnue.'], 400);
        }
        // La ludothèque de l'association ne se renseigne que par un administrateur, avec sa propre mémoire de rapprochements.
        if ('association' === $target && !$this->isGranted('ROLE_ADMIN')) {
            return $this->json(['error' => 'Réservé aux administrateurs.'], 403);
        }
        if (!\is_string($csv) || '' === trim($csv)) {
            return $this->json(['error' => 'Déposez le fichier CSV exporté de MyLudo.'], 400);
        }
        if (\strlen($csv) > self::MAX_CSV_BYTES) {
            return $this->json(['error' => 'Fichier trop volumineux (3 Mo au plus).'], 413);
        }

        try {
            $rows = $parser->parse($csv);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }
        if ([] === $rows) {
            return $this->json(['error' => 'Aucun jeu dans ce fichier.'], 422);
        }
        if (\count($rows) > self::MAX_ROWS) {
            return $this->json(['error' => 'Trop de jeux ('.self::MAX_ROWS.' au plus).'], 413);
        }

        $matched = $memory->apply($matcher->match($rows), 'association' === $target ? null : (int) $this->appUser()->getId());
        $count = static fn (string $status) => \count(array_filter($matched, static fn (array $r) => $r['status'] === $status));

        return $this->json([
            'rows' => $matched,
            'summary' => [
                'total' => \count($matched),
                'matched' => $count('matched'),
                'ambiguous' => $count('ambiguous'),
                'unmatched' => $count('unmatched'),
            ],
        ]);
    }

    /**
     * Ajoute à la ludothèque du joueur les jeux confirmés : `{items: [{gameId, myludoId?, rating?, codes?, title?, subtitle?, year?, isExpansion?}]}`.
     * Les cinq derniers champs n'alimentent que les codes-barres ({@see BarcodeImporter}).
     */
    #[Route('/api/myludo/import', name: 'api_myludo_import', methods: ['POST'])]
    public function import(
        Request $request,
        Connection $conn,
        UserGameRepository $userGames,
        AssociationGameRepository $associationGames,
        UserPreferenceService $prefService,
        BarcodeImporter $barcodes,
        LinkMemory $memory,
    ): JsonResponse {
        $user = $this->appUser();
        $body = json_decode($request->getContent(), true);
        $items = $body['items'] ?? null;
        $target = $body['target'] ?? 'me';
        if (!\in_array($target, ['me', 'association'], true)) {
            return $this->json(['error' => 'Destination inconnue.'], 400);
        }
        // La ludothèque de l'association ne se renseigne que par un administrateur.
        if ('association' === $target && !$this->isGranted('ROLE_ADMIN')) {
            return $this->json(['error' => 'Réservé aux administrateurs.'], 403);
        }
        if (!\is_array($items) || !array_is_list($items) || [] === $items) {
            return $this->json(['error' => 'Aucun jeu à importer.'], 400);
        }
        if (\count($items) > self::MAX_ROWS) {
            return $this->json(['error' => 'Trop de jeux ('.self::MAX_ROWS.' au plus).'], 413);
        }

        $ratings = [];
        $barcodeItems = [];
        $links = [];
        foreach ($items as $item) {
            $gameId = \is_array($item) ? ($item['gameId'] ?? null) : null;
            if (!\is_int($gameId) || $gameId < 1) {
                return $this->json(['error' => 'Jeu invalide.'], 400);
            }
            $codes = \is_array($item['codes'] ?? null) ? $item['codes'] : [];
            if (\count($codes) > Barcode::MAX_PER_ITEM) {
                return $this->json(['error' => 'Trop de codes-barres pour un jeu ('.Barcode::MAX_PER_ITEM.' au plus).'], 400);
            }
            $year = $item['year'] ?? null;
            $barcodeItems[] = [
                'gameId' => $gameId,
                'codes' => Barcode::normalizeAll($codes),
                'title' => \is_string($item['title'] ?? null) ? $item['title'] : '',
                'subtitle' => \is_string($item['subtitle'] ?? null) ? $item['subtitle'] : '',
                'year' => \is_int($year) && $year >= 1000 && $year <= 2100 ? $year : null,
                'isExpansion' => true === ($item['isExpansion'] ?? null),
            ];
            $myludoId = $item['myludoId'] ?? null;
            if (\is_string($myludoId) && '' !== $myludoId) {
                $links[$myludoId] = $gameId;
            }
            $rating = $item['rating'] ?? null;
            $rating = \is_int($rating) || \is_float($rating) ? (float) $rating : null;
            $ratings[$gameId] = null !== $rating && $rating > 0 && $rating <= 10 ? $rating : ($ratings[$gameId] ?? null);
        }

        // Seuls des jeux du catalogue entrent : un identifiant inventé ne doit pas créer de ligne.
        $known = array_map('intval', $conn->fetchFirstColumn(
            'SELECT id FROM game WHERE id IN ('.implode(',', array_fill(0, \count($ratings), '?')).')',
            array_keys($ratings),
        ));
        if (\count($known) !== \count($ratings)) {
            return $this->json(['error' => 'Un des jeux n\'existe pas dans le catalogue.'], 422);
        }

        if ('association' === $target) {
            // Les notes personnelles sont celles d'un joueur : elles n'ont pas de sens pour la ludothèque commune.
            $result = $associationGames->addMany(array_keys($ratings), $user);
            $rated = 0;
        } else {
            $result = $userGames->addMany($user, $ratings);
            $prefService->recompute($user);
            $rated = \count(array_filter($ratings, static fn ($r) => null !== $r));
        }

        $memory->remember('association' === $target ? null : (int) $user->getId(), $links);
        $barcodes->import($barcodeItems, $user, 'association' === $target);

        return $this->json([
            'total' => \count($ratings),
            'added' => $result['added'],
            'existing' => $result['existing'],
            'rated' => $rated,
            'target' => $target,
        ]);
    }
}
