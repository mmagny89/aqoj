<?php

declare(strict_types=1);

namespace App\Video;

use Doctrine\DBAL\Connection;

/**
 * Arbitrage administrateur des rapprochements vidéo ↔ jeu (F17). Chaque geste est idempotent.
 *
 * Un rattachement posé ici est `manual` ; un détachement ou un « ignorer » est `detached` : la passe de
 * synchronisation ne réécrit ni l'un ni l'autre. Une seule vidéo `auto` ou `manual` par jeu.
 */
final class VideoCuration
{
    public const OK = 'ok';
    public const NOT_FOUND = 'not_found';
    public const UNAVAILABLE = 'unavailable';
    public const CONFLICT = 'conflict';
    public const WRONG_STATE = 'wrong_state';
    private const PENDING_BATCH = 30;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Vidéos à arbitrer (`pending` disponibles, avec jeux candidats) et vidéos rattachées automatiquement (détachables).
     *
     * Les `pending` sont servies par lots de `PENDING_BATCH` (les plus récentes d'abord) : chaque ligne lance une recherche
     * de candidats, qui prenait 77 s pour 1 851 vidéos et dépassait le délai du serveur. `pendingTotal` donne le total.
     *
     * @return array{pending: list<array<string, mixed>>, pendingTotal: int, auto: list<array<string, mixed>>}
     */
    public function queue(): array
    {
        $pending = [];
        $pendingTotal = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM rule_video WHERE available AND match_status = 'pending'");
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, youtube_id, title, published_at FROM rule_video WHERE available AND match_status = 'pending' ORDER BY published_at DESC, id DESC LIMIT ".self::PENDING_BATCH,
        );
        foreach ($rows as $row) {
            $pending[] = [
                'id' => (int) $row['id'],
                'youtubeId' => (string) $row['youtube_id'],
                'title' => (string) $row['title'],
                'publishedAt' => (string) $row['published_at'],
                'candidates' => $this->candidates((string) $row['title']),
            ];
        }

        $auto = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'youtubeId' => (string) $row['youtube_id'],
            'title' => (string) $row['title'],
            'game' => ['id' => (int) $row['game_id'], 'name' => (string) $row['name']],
        ], $this->connection->fetchAllAssociative(
            "SELECT v.id, v.youtube_id, v.title, g.id AS game_id, g.name
             FROM rule_video v JOIN game g ON g.id = v.game_id
             WHERE v.available AND v.match_status = 'auto' ORDER BY g.name",
        ));

        return ['pending' => $pending, 'pendingTotal' => $pendingTotal, 'auto' => $auto];
    }

    /**
     * Jeux de base dont le nom contient le titre de la vidéo (sans préfixe), au plus 5.
     *
     * `currentVideo` : titre de la vidéo déjà rattachée au jeu (le remplacement demande alors confirmation), sinon null.
     *
     * @return list<array{id: int, name: string, currentVideo: string|null}>
     */
    private function candidates(string $title): array
    {
        $needle = trim(TitleNormalizer::stripPrefix($title));
        if ('' === $needle) {
            return [];
        }
        $like = '%'.addcslashes($needle, '\\%_').'%';
        $rows = $this->connection->fetchAllAssociative(
            "SELECT g.id, g.name,
                    (SELECT v.title FROM rule_video v WHERE v.game_id = g.id AND v.match_status IN ('auto', 'manual') LIMIT 1) AS current_video
             FROM game g WHERE g.is_expansion = FALSE AND g.name ILIKE ? ORDER BY g.name LIMIT 5",
            [$like],
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'currentVideo' => null === $r['current_video'] ? null : (string) $r['current_video'],
        ], $rows);
    }

    /**
     * Rattache la vidéo au jeu (`manual`). Si le jeu a déjà une autre vidéo, il faut `replace` : elle passe alors `detached`.
     *
     * @return array{status: string, current?: array{id: int, title: string}}
     */
    public function attach(int $videoId, int $gameId, bool $replace): array
    {
        return $this->connection->transactional(function () use ($videoId, $gameId, $replace): array {
            // Sérialise les gestes concurrents sur un même jeu : « une seule vidéo par jeu » tient sans index.
            $this->connection->executeStatement('SELECT pg_advisory_xact_lock(?)', [$gameId]);

            $video = $this->connection->fetchAssociative('SELECT id, game_id, match_status, available FROM rule_video WHERE id = ? FOR UPDATE', [$videoId]);
            $isBase = false !== $this->connection->fetchOne('SELECT 1 FROM game WHERE id = ? AND is_expansion = FALSE', [$gameId]);
            if (false === $video || !$isBase) {
                return ['status' => self::NOT_FOUND];
            }
            if ('manual' === $video['match_status'] && (int) $video['game_id'] === $gameId) {
                return ['status' => self::OK];
            }
            if (!$video['available']) {
                return ['status' => self::UNAVAILABLE];
            }

            $current = $this->connection->fetchAssociative(
                "SELECT id, title FROM rule_video WHERE game_id = ? AND id <> ? AND match_status IN ('auto', 'manual')",
                [$gameId, $videoId],
            );
            if (false !== $current) {
                if (!$replace) {
                    return ['status' => self::CONFLICT, 'current' => ['id' => (int) $current['id'], 'title' => (string) $current['title']]];
                }
                $this->connection->executeStatement(
                    "UPDATE rule_video SET match_status = 'detached', game_id = NULL WHERE game_id = ? AND id <> ? AND match_status IN ('auto', 'manual')",
                    [$gameId, $videoId],
                );
            }
            $this->connection->executeStatement("UPDATE rule_video SET match_status = 'manual', game_id = ? WHERE id = ?", [$gameId, $videoId]);

            return ['status' => self::OK];
        });
    }

    /**
     * « Ignorer » (`$attached` faux : la vidéo doit être en attente) ou « détacher » (`$attached` vrai : `auto` ou `manual`).
     * Déjà `detached` : sans effet.
     */
    public function detach(int $videoId, bool $attached): string
    {
        return $this->connection->transactional(function () use ($videoId, $attached): string {
            $video = $this->connection->fetchAssociative('SELECT match_status FROM rule_video WHERE id = ? FOR UPDATE', [$videoId]);
            if (false === $video) {
                return self::NOT_FOUND;
            }
            $status = (string) $video['match_status'];
            if ('detached' === $status) {
                return self::OK;
            }
            if (\in_array($status, ['auto', 'manual'], true) !== $attached) {
                return self::WRONG_STATE;
            }
            $this->connection->executeStatement("UPDATE rule_video SET match_status = 'detached', game_id = NULL WHERE id = ?", [$videoId]);

            return self::OK;
        });
    }
}
