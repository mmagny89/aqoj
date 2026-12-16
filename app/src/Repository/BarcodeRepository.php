<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * Liens validés (`game_barcode`, un code → un jeu) et propositions à modérer (`barcode_proposal`),
 * hors mapping Doctrine comme `association_game`.
 */
class BarcodeRepository
{
    public const SOURCE_ASSOCIATION = 'association';
    public const SOURCE_MYLUDO = 'myludo';

    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * @param list<string> $codes
     *
     * @return array<int|string, int> code => jeu lié (PHP change en entier une clé sans zéro en tête)
     */
    public function linkedGames(array $codes): array
    {
        if ([] === $codes) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, \count($codes), '?'));
        $links = [];
        foreach ($this->conn->fetchAllAssociative("SELECT code, game_id FROM game_barcode WHERE code IN ($placeholders)", $codes) as $row) {
            $links[(string) $row['code']] = (int) $row['game_id'];
        }

        return $links;
    }

    /** Crée le lien si le code est libre, sans jamais en remplacer un. Rend le jeu lié au code après l'opération. */
    public function link(string $code, int $gameId, string $source): int
    {
        $this->conn->executeStatement(
            'INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, ?) ON CONFLICT (code) DO NOTHING',
            [$code, $gameId, $source],
        );

        return (int) $this->conn->fetchOne('SELECT game_id FROM game_barcode WHERE code = ?', [$code]);
    }

    public function hasProposal(string $code, int $gameId): bool
    {
        return false !== $this->conn->fetchOne('SELECT 1 FROM barcode_proposal WHERE code = ? AND game_id = ?', [$code, $gameId]);
    }

    public function propose(string $code, int $gameId, ?int $userId): void
    {
        $this->conn->executeStatement(
            'INSERT INTO barcode_proposal (code, game_id, user_id) VALUES (?, ?, ?) ON CONFLICT (code, game_id) DO NOTHING',
            [$code, $gameId, $userId],
        );
    }
}
