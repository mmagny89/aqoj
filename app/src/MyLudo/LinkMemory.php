<?php

declare(strict_types=1);

namespace App\MyLudo;

use Doctrine\DBAL\Connection;

/**
 * Mémoire des rapprochements MyLudo → catalogue d'un joueur : un jeu associé une fois l'est aux imports suivants
 * (collection et parties partagent l'identifiant MyLudo du jeu). La ludothèque de l'association a la sienne
 * (`$userId` nul, table `myludo_link_association`), partagée entre administrateurs et distincte de celle de chacun. Le choix du joueur prime sur le rapprochement
 * automatique ; il se corrige à l'import suivant, qui le réécrit. Rien ne sort de la base, aucun appel externe.
 */
final readonly class LinkMemory
{
    public function __construct(private Connection $conn, private Matcher $matcher)
    {
    }

    /**
     * Remplace par le jeu mémorisé la proposition des lignes dont l'identifiant MyLudo a déjà été associé.
     *
     * @param list<array<string, mixed>> $rows lignes rapprochées par {@see Matcher::match()} (clé `id` = identifiant MyLudo)
     *
     * @return list<array<string, mixed>>
     */
    public function apply(array $rows, ?int $userId): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (array $r): string => (string) ($r['id'] ?? ''), $rows))));
        if ([] === $ids) {
            return $rows;
        }
        $in = implode(',', array_fill(0, \count($ids), '?'));
        $links = null === $userId
            ? $this->conn->fetchAllKeyValue("SELECT myludo_id, game_id FROM myludo_link_association WHERE myludo_id IN ($in)", $ids)
            : $this->conn->fetchAllKeyValue("SELECT myludo_id, game_id FROM myludo_link WHERE user_id = ? AND myludo_id IN ($in)", [$userId, ...$ids]);
        if ([] === $links) {
            return $rows;
        }
        $games = $this->matcher->gamesByIds(array_values(array_unique(array_map('intval', $links))));

        return array_map(static function (array $row) use ($links, $games): array {
            $game = isset($links[$row['id'] ?? '']) ? ($games[(int) $links[$row['id']]] ?? null) : null;
            if (null === $game) {
                return $row;
            }
            unset($row['candidates']);

            return ['status' => 'matched', 'game' => $game, 'remembered' => true] + $row;
        }, $rows);
    }

    /**
     * @param array<string, int> $links identifiant MyLudo => identifiant du jeu du catalogue (déjà vérifié)
     */
    public function remember(?int $userId, array $links): void
    {
        foreach ($links as $myludoId => $gameId) {
            $myludoId = (string) $myludoId;
            if ('' === $myludoId || \strlen($myludoId) > 40) {
                continue;
            }
            if (null === $userId) {
                $this->conn->executeStatement(
                    'INSERT INTO myludo_link_association (myludo_id, game_id) VALUES (?, ?)
                     ON CONFLICT (myludo_id) DO UPDATE SET game_id = EXCLUDED.game_id, updated_at = NOW()',
                    [$myludoId, $gameId],
                );
                continue;
            }
            $this->conn->executeStatement(
                'INSERT INTO myludo_link (user_id, myludo_id, game_id) VALUES (?, ?, ?)
                 ON CONFLICT (user_id, myludo_id) DO UPDATE SET game_id = EXCLUDED.game_id, updated_at = NOW()',
                [$userId, $myludoId, $gameId],
            );
        }
    }
}
