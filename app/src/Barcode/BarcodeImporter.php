<?php

declare(strict_types=1);

namespace App\Barcode;

use App\Entity\User;
use App\MyLudo\Matcher;
use App\Repository\BarcodeRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Ce qu'un import MyLudo apprend des codes-barres. Les couples code ↔ jeu viennent du navigateur, donc
 * falsifiables : un membre n'obtient un lien validé que si le serveur retrouve seul le même jeu, sinon sa
 * ligne ne laisse qu'une proposition. Un lien validé n'est jamais remplacé.
 */
final class BarcodeImporter
{
    public function __construct(
        private readonly BarcodeRepository $barcodes,
        private readonly Matcher $matcher,
        private readonly Connection $conn,
        private readonly RateLimiterFactoryInterface $barcodeProposalLimiter,
    ) {
    }

    /**
     * @param list<array{gameId: int, codes: list<string>, title: string, subtitle: string, year: ?int}> $items
     *                                                                                                        jeux existants, codes déjà normalisés
     */
    public function import(array $items, User $user, bool $forAssociation): void
    {
        $items = array_values(array_filter($items, static fn (array $item) => [] !== $item['codes']));
        if ([] === $items) {
            return;
        }

        $verified = $forAssociation ? array_fill(0, \count($items), true) : $this->verify($items);

        // Tout l'envoi d'abord : un code porté par deux jeux ne doit en valider aucun.
        $games = [];
        foreach ($items as $i => $item) {
            foreach ($item['codes'] as $code) {
                $games[$code][$item['gameId']] = ($games[$code][$item['gameId']] ?? false) || $verified[$i];
            }
        }

        $links = $this->barcodes->linkedGames(array_map('strval', array_keys($games)));
        $source = $forAssociation ? BarcodeRepository::SOURCE_ASSOCIATION : BarcodeRepository::SOURCE_MYLUDO;
        // Les propositions de l'association ne portent pas d'auteur et ne sont pas plafonnées.
        $authorId = $forAssociation ? null : $user->getId();
        $limiter = $forAssociation ? null : $this->barcodeProposalLimiter->create((string) $user->getId());
        $exhausted = false;

        foreach ($games as $code => $candidates) {
            $code = (string) $code;
            foreach ($candidates as $gameId => $trusted) {
                if (!isset($links[$code]) && $trusted && 1 === \count($candidates)) {
                    $links[$code] = $this->barcodes->link($code, $gameId, $source);
                }
                if (($links[$code] ?? null) === $gameId || $exhausted || $this->barcodes->hasProposal($code, $gameId)) {
                    continue;
                }
                if (null !== $limiter && !$limiter->consume()->isAccepted()) {
                    $exhausted = true;
                    continue;
                }
                $this->barcodes->propose($code, $gameId, $authorId);
            }
        }
    }

    /**
     * Rejoue le rapprochement de l'analyse : vrai si le serveur reconnaît seul le jeu annoncé.
     *
     * @param non-empty-list<array{gameId: int, codes: list<string>, title: string, subtitle: string, year: ?int}> $items
     *
     * @return array<int, bool> indice de l'élément => reconnu
     */
    private function verify(array $items): array
    {
        $ids = array_values(array_unique(array_column($items, 'gameId')));
        // L'envoi ne dit pas si la ligne est une extension : on prend le type du jeu annoncé.
        $expansions = array_flip(array_map('intval', $this->conn->fetchFirstColumn(
            'SELECT id FROM game WHERE is_expansion AND id IN ('.implode(',', array_fill(0, \count($ids), '?')).')',
            $ids,
        )));

        $rows = [];
        foreach ($items as $i => $item) {
            $rows[] = [
                'index' => $i,
                'title' => $item['title'],
                'subtitle' => $item['subtitle'],
                'year' => $item['year'],
                'isExpansion' => isset($expansions[$item['gameId']]),
            ];
        }

        $verified = [];
        foreach ($this->matcher->match($rows) as $i => $row) {
            $verified[$i] = 'matched' === $row['status'] && $row['game']['id'] === $items[$i]['gameId'];
        }

        return $verified;
    }
}
