<?php

declare(strict_types=1);

namespace App\Repository;

use App\Barcode\Barcode;
use Doctrine\DBAL\Connection;

/**
 * Liens validés (`game_barcode`, un code → un jeu) et propositions à modérer (`barcode_proposal`),
 * hors mapping Doctrine comme `association_game`.
 */
class BarcodeRepository
{
    public const SOURCE_ASSOCIATION = 'association';
    public const SOURCE_MYLUDO = 'myludo';
    public const SOURCE_ADMIN = 'admin';

    public const PAGE_SIZE = 20;

    public const APPROVED = 'approved';
    public const CONFLICT = 'conflict';
    public const GONE = 'gone';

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

    public function pendingCount(): int
    {
        return (int) $this->conn->fetchOne('SELECT COUNT(*) FROM barcode_proposal');
    }

    /**
     * File de modération, la plus ancienne proposition d'abord. `author` nul = import (association ou compte supprimé),
     * `current*` = jeu actuellement lié au code.
     *
     * @return list<array<string, mixed>>
     */
    public function proposals(int $offset): array
    {
        return $this->conn->fetchAllAssociative(
            'SELECT p.id, p.code, p.created_at, u.email AS author,
                    g.id AS game_id, g.name AS game_name, g.year_published AS game_year,
                    c.id AS current_id, c.name AS current_name, c.year_published AS current_year
               FROM barcode_proposal p
               JOIN game g ON g.id = p.game_id
               LEFT JOIN app_user u ON u.id = p.user_id
               LEFT JOIN game_barcode b ON b.code = p.code
               LEFT JOIN game c ON c.id = b.game_id
              ORDER BY p.created_at, p.id
              LIMIT ? OFFSET ?',
            [self::PAGE_SIZE, $offset],
        );
    }

    /**
     * Valide une proposition : le lien passe à la source `admin` et toutes les propositions du code disparaissent,
     * auteurs compris. Un lien vers un autre jeu n'est remplacé qu'avec `$replace`.
     *
     * @return self::APPROVED|self::CONFLICT|self::GONE
     */
    public function approve(int $proposalId, bool $replace): string
    {
        return $this->conn->transactional(function () use ($proposalId, $replace): string {
            // Toutes les lignes du code, verrouillées dans le même ordre : deux validations concurrentes
            // s'attendent au lieu de s'interbloquer, et la seconde ne trouve plus rien.
            $rows = $this->conn->fetchAllAssociative(
                'SELECT id, code, game_id FROM barcode_proposal
                  WHERE code = (SELECT code FROM barcode_proposal WHERE id = ?) ORDER BY id FOR UPDATE',
                [$proposalId],
            );
            $proposal = array_column($rows, null, 'id')[$proposalId] ?? null;
            if (null === $proposal) {
                return self::GONE;
            }

            $code = (string) $proposal['code'];
            $gameId = (int) $proposal['game_id'];
            if ($this->link($code, $gameId, self::SOURCE_ADMIN) !== $gameId && !$replace) {
                return self::CONFLICT;
            }
            $this->relink($code, $gameId);
            $this->conn->executeStatement('DELETE FROM barcode_proposal WHERE code = ?', [$code]);

            return self::APPROVED;
        });
    }

    /** Supprime la proposition, sans toucher au lien ; faux si elle n'existe plus. */
    public function reject(int $proposalId): bool
    {
        return 0 < $this->conn->executeStatement('DELETE FROM barcode_proposal WHERE id = ?', [$proposalId]);
    }

    /**
     * Liens validés dont le code ou le nom du jeu (affiché ou d'origine) contient la recherche.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function searchLinks(string $query, int $offset): array
    {
        $from = 'FROM game_barcode b JOIN game g ON g.id = b.game_id
                 WHERE b.code LIKE :like OR b.code = :code
                    OR unaccent(LOWER(g.name)) LIKE unaccent(LOWER(:like))
                    OR unaccent(LOWER(COALESCE(g.name_original, \'\'))) LIKE unaccent(LOWER(:like))
                    OR unaccent(LOWER(g.alt_names::text)) LIKE unaccent(LOWER(:like))';
        $params = [
            'like' => '%'.addcslashes($query, '%_\\').'%',
            // Un UPC-A saisi tel qu'imprimé retrouve le code complété d'un zéro.
            'code' => Barcode::normalize($query) ?? $query,
        ];

        return [
            'items' => $this->conn->fetchAllAssociative(
                "SELECT b.code, b.source, g.id AS game_id, g.name AS game_name, g.year_published AS game_year $from
                 ORDER BY g.name, b.code LIMIT :limit OFFSET :offset",
                $params + ['limit' => self::PAGE_SIZE, 'offset' => $offset],
            ),
            'total' => (int) $this->conn->fetchOne("SELECT COUNT(*) $from", $params),
        ];
    }

    /** Fait pointer un lien existant vers un jeu, avec la source `admin` ; faux si le code n'est pas lié. */
    public function relink(string $code, int $gameId): bool
    {
        return 0 < $this->conn->executeStatement(
            'UPDATE game_barcode SET game_id = ?, source = ? WHERE code = ?',
            [$gameId, self::SOURCE_ADMIN, $code],
        );
    }

    public function unlink(string $code): bool
    {
        return 0 < $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ?', [$code]);
    }
}
