<?php

declare(strict_types=1);

namespace App\Barcode;

use App\Entity\User;
use App\MyLudo\Matcher;
use App\Repository\BarcodeRepository;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Ce qu'un import MyLudo apprend des codes-barres. Les couples code ↔ jeu viennent du navigateur, donc
 * falsifiables : un membre n'obtient un lien validé que si le serveur retrouve seul le même jeu, sinon sa
 * ligne ne laisse qu'une proposition. Un lien validé n'est jamais remplacé, et un code déjà lié à un autre jeu ne se complète que par modération.
 */
final class BarcodeImporter
{
    public function __construct(
        private readonly BarcodeRepository $barcodes,
        private readonly Matcher $matcher,
        private readonly RateLimiterFactoryInterface $barcodeProposalLimiter,
    ) {
    }

    /**
     * @param list<array{gameId: int, codes: list<string>, title: string, subtitle: string, year: ?int, isExpansion: bool}> $items
     *                                                                                                                             jeux existants, codes déjà normalisés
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
            // Un code libre se lie d'emblée à tous les jeux de l'envoi de l'association (deux boîtes, un même code) ; pour un
            // membre, un seul jeu reconnu suffit, deux ne valident rien. Un code déjà lié à un autre jeu passe par la modération.
            $free = [] === ($links[$code] ?? []);
            foreach ($candidates as $gameId => $trusted) {
                if ($free && $trusted && ($forAssociation || 1 === \count($candidates))) {
                    $this->barcodes->link($code, $gameId, $source);
                    $links[$code][] = $gameId;
                }
                if (\in_array($gameId, $links[$code] ?? [], true) || $exhausted || $this->barcodes->hasProposal($code, $gameId)) {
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
     * Rejoue le rapprochement de l'analyse, avec le type (jeu ou extension) de la ligne : vrai si le serveur reconnaît seul le jeu annoncé.
     *
     * @param non-empty-list<array{gameId: int, codes: list<string>, title: string, subtitle: string, year: ?int, isExpansion: bool}> $items
     *
     * @return array<int, bool> indice de l'élément => reconnu
     */
    private function verify(array $items): array
    {
        $rows = [];
        foreach ($items as $i => $item) {
            $rows[] = [
                'index' => $i,
                'title' => $item['title'],
                'subtitle' => $item['subtitle'],
                'year' => $item['year'],
                'isExpansion' => $item['isExpansion'],
            ];
        }

        $verified = [];
        foreach ($this->matcher->match($rows) as $i => $row) {
            $verified[$i] = 'matched' === $row['status'] && $row['game']['id'] === $items[$i]['gameId'];
        }

        return $verified;
    }
}
