<?php

declare(strict_types=1);

namespace App\Barcode;

use App\Entity\User;
use App\Repository\BarcodeRepository;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Ce qu'un import MyLudo apprend des codes-barres. Les couples code ↔ jeu viennent du navigateur, donc
 * falsifiables, et le serveur n'a aucun moyen de savoir que le code appartient à la boîte du jeu (retrouver le
 * jeu par son titre ne prouve rien : le titre est envoyé avec le code). Un membre ne laisse donc que des
 * propositions, que la modération valide ; seul un administrateur (ludothèque de l'association) lie d'emblée.
 * Un lien validé n'est jamais remplacé, et un code déjà lié à un autre jeu ne se complète que par modération.
 */
final class BarcodeImporter
{
    public function __construct(
        private readonly BarcodeRepository $barcodes,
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

        // Tout l'envoi d'abord : les jeux portés par un même code se regroupent avant toute écriture.
        $games = [];
        foreach ($items as $item) {
            foreach ($item['codes'] as $code) {
                $games[$code][$item['gameId']] = ($games[$code][$item['gameId']] ?? false) || $forAssociation;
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
            // Un code libre se lie d'emblée à tous les jeux de l'envoi de l'association (deux boîtes, un même code) ; un envoi de
            // membre n'est jamais lié d'emblée. Un code déjà lié à un autre jeu passe par la modération.
            $free = [] === ($links[$code] ?? []);
            foreach ($candidates as $gameId => $trusted) {
                if ($free && $trusted) {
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
}
