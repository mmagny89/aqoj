<?php

declare(strict_types=1);

namespace App\Video;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * Importe la playlist LudoChrono dans `rule_video` puis rapproche chaque vidéo d'un jeu de base.
 *
 * L'appel à YouTube se fait d'abord, en entier : un échec (quota, clé) laisse la table intacte.
 * Un rattachement `manual` ou `detached` n'est jamais réécrit.
 */
final class VideoSynchronizer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly YoutubePlaylistClient $client,
    ) {
    }

    /**
     * @return array{vues: int, creees: int, indisponibles: int, auto: int, pending: int, manual: int, detached: int}
     *
     * @throws YoutubeApiException
     */
    public function sync(): array
    {
        $items = $this->client->fetchAll();
        $now = new \DateTimeImmutable();
        $report = ['vues' => \count($items), 'creees' => 0, 'indisponibles' => 0, 'auto' => 0, 'pending' => 0, 'manual' => 0, 'detached' => 0];

        $this->connection->transactional(function () use ($items, $now, &$report): void {
            $seen = [];
            foreach ($items as $item) {
                $seen[] = $item['youtube_id'];
                if ($item['available'] && null !== $item['published_at']) {
                    $inserted = $this->connection->fetchOne(
                        "INSERT INTO rule_video (youtube_id, title, published_at, match_status, available, fetched_at)
                         VALUES (?, ?, ?, 'pending', TRUE, ?)
                         ON CONFLICT (youtube_id) DO UPDATE
                           SET title = EXCLUDED.title, published_at = EXCLUDED.published_at, available = TRUE, fetched_at = EXCLUDED.fetched_at
                         RETURNING (xmax = 0)",
                        [$item['youtube_id'], mb_substr($item['title'], 0, 255), $this->utc($item['published_at']), $this->utc($now)],
                        [Types::STRING, Types::STRING, Types::STRING, Types::STRING],
                    );
                    $report['creees'] += $inserted ? 1 : 0;
                } else {
                    // Supprimée ou privée : on garde la ligne et son rattachement, on cesse de l'afficher.
                    $this->connection->executeStatement('UPDATE rule_video SET available = FALSE, fetched_at = ? WHERE youtube_id = ?', [$this->utc($now), $item['youtube_id']]);
                }
            }

            // Passe complète : une vidéo connue qui n'est plus dans la playlist a été retirée côté YouTube.
            if ([] !== $seen) {
                $this->connection->executeStatement(
                    'UPDATE rule_video SET available = FALSE WHERE available AND youtube_id NOT IN (?)',
                    [$seen],
                    [\Doctrine\DBAL\ArrayParameterType::STRING],
                );
            }

            $this->match();
        });

        $report['indisponibles'] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM rule_video WHERE NOT available');
        foreach ($this->connection->fetchAllKeyValue('SELECT match_status, COUNT(*) FROM rule_video WHERE available GROUP BY match_status') as $status => $count) {
            $report[$status] = (int) $count;
        }

        return $report;
    }

    /**
     * Rapproche les vidéos `auto` et `pending` disponibles ; ne touche ni `manual` ni `detached`.
     */
    private function match(): void
    {
        /** @var array<string, list<int>> $byName nom normalisé → jeux de base */
        $byName = [];
        foreach ($this->connection->iterateKeyValue('SELECT id, name FROM game WHERE is_expansion = FALSE') as $id => $name) {
            $key = TitleNormalizer::normalize((string) $name);
            if ('' !== $key) {
                $byName[$key][] = (int) $id;
            }
        }

        // Un jeu déjà tenu par un rattachement manuel garde sa vidéo : une vidéo automatique ne la remplace jamais.
        $held = array_map('intval', $this->connection->fetchFirstColumn("SELECT DISTINCT game_id FROM rule_video WHERE match_status = 'manual' AND game_id IS NOT NULL"));

        $videos = $this->connection->fetchAllAssociative(
            "SELECT id, title, published_at, game_id, match_status FROM rule_video WHERE available AND match_status IN ('auto', 'pending')",
        );

        /** @var array<int, list<array{id: int, at: string}>> $candidates jeu → vidéos qui le visent */
        $candidates = [];
        foreach ($videos as $video) {
            $key = TitleNormalizer::forVideo((string) $video['title']);
            $games = '' === $key ? [] : array_values(array_unique($byName[$key] ?? []));
            if (1 === \count($games)) {
                $candidates[$games[0]][] = ['id' => (int) $video['id'], 'at' => (string) $video['published_at']];
            }
        }

        /** @var array<int, int> $winners vidéo → jeu */
        $winners = [];
        foreach ($candidates as $gameId => $list) {
            if (\in_array($gameId, $held, true)) {
                continue;
            }
            usort($list, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));
            // À égalité de date, aucun choix au hasard : toutes restent en attente.
            if (1 === \count($list) || $list[0]['at'] !== $list[1]['at']) {
                $winners[$list[0]['id']] = $gameId;
            }
        }

        foreach ($videos as $video) {
            $id = (int) $video['id'];
            $status = isset($winners[$id]) ? 'auto' : 'pending';
            $gameId = $winners[$id] ?? null;
            if ($status === $video['match_status'] && $gameId === (null === $video['game_id'] ? null : (int) $video['game_id'])) {
                continue;
            }
            $this->connection->executeStatement('UPDATE rule_video SET match_status = ?, game_id = ? WHERE id = ?', [$status, $gameId, $id]);
        }
    }

    private function utc(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
