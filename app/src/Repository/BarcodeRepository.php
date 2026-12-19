<?php

declare(strict_types=1);

namespace App\Repository;

use App\Barcode\Barcode;
use Doctrine\DBAL\Connection;

/**
 * Liens validés (`game_barcode`, un code → un ou plusieurs jeux : Behind et Behind: Purple portent le même) et propositions à modérer (`barcode_proposal`),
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
     * @return array<int|string, list<int>> code => jeux liés, le plus ancien lien d'abord (PHP change en entier une clé sans zéro en tête)
     */
    public function linkedGames(array $codes): array
    {
        if ([] === $codes) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, \count($codes), '?'));
        $links = [];
        foreach ($this->conn->fetchAllAssociative("SELECT code, game_id FROM game_barcode WHERE code IN ($placeholders) ORDER BY created_at, game_id", $codes) as $row) {
            $links[(string) $row['code']][] = (int) $row['game_id'];
        }

        return $links;
    }

    /** Ajoute le lien code ↔ jeu, sans toucher aux autres jeux du code ni à la source d'un lien existant. */
    public function link(string $code, int $gameId, string $source): void
    {
        $this->conn->executeStatement(
            'INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, ?) ON CONFLICT (code, game_id) DO NOTHING',
            [$code, $gameId, $source],
        );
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
     * `current*` = un autre jeu déjà lié au code (le plus ancien lien).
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
               LEFT JOIN LATERAL (
                    SELECT c2.id, c2.name, c2.year_published
                      FROM game_barcode b JOIN game c2 ON c2.id = b.game_id
                     WHERE b.code = p.code AND b.game_id <> p.game_id
                     ORDER BY b.created_at, b.game_id LIMIT 1
               ) c ON TRUE
              ORDER BY p.created_at, p.id
              LIMIT ? OFFSET ?',
            [self::PAGE_SIZE, $offset],
        );
    }

    /**
     * Valide une proposition : le lien passe à la source `admin` et toutes les propositions du code disparaissent,
     * auteurs compris. Si le code porte déjà un autre jeu, il faut choisir : `$add` garde les autres jeux (un même code
     * sur deux boîtes), `$replace` les retire ; sans l'un ni l'autre, c'est un conflit.
     *
     * @return self::APPROVED|self::CONFLICT|self::GONE
     */
    public function approve(int $proposalId, bool $replace, bool $add = false): string
    {
        return $this->conn->transactional(function () use ($proposalId, $replace, $add): string {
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
            $others = $this->conn->fetchOne('SELECT 1 FROM game_barcode WHERE code = ? AND game_id <> ? LIMIT 1', [$code, $gameId]);
            if (false !== $others && !$replace && !$add) {
                return self::CONFLICT;
            }
            if ($replace) {
                $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ? AND game_id <> ?', [$code, $gameId]);
            }
            $this->put($code, $gameId);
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

    /**
     * Remplace le lien du code vers `$from` par un lien vers `$gameId` (source `admin`) ; sans `$from`, tous les jeux du code
     * sont remplacés. Faux si le code (ou ce jeu) n'est pas lié.
     */
    public function relink(string $code, int $gameId, ?int $from = null): bool
    {
        return $this->conn->transactional(function () use ($code, $gameId, $from): bool {
            $removed = null === $from
                ? $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ?', [$code])
                : $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ? AND game_id = ?', [$code, $from]);
            if (0 === $removed) {
                return false;
            }
            $this->put($code, $gameId);

            return true;
        });
    }

    /** Retire le lien du code vers `$gameId`, ou tous ses liens sans `$gameId`. */
    public function unlink(string $code, ?int $gameId = null): bool
    {
        return 0 < (null === $gameId
            ? $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ?', [$code])
            : $this->conn->executeStatement('DELETE FROM game_barcode WHERE code = ? AND game_id = ?', [$code, $gameId]));
    }

    /** Pose le lien avec la source `admin`, même s'il existait déjà. */
    private function put(string $code, int $gameId): void
    {
        $this->conn->executeStatement(
            'INSERT INTO game_barcode (code, game_id, source) VALUES (?, ?, ?) ON CONFLICT (code, game_id) DO UPDATE SET source = EXCLUDED.source',
            [$code, $gameId, self::SOURCE_ADMIN],
        );
    }
}
