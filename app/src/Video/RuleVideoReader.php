<?php

declare(strict_types=1);

namespace App\Video;

use Doctrine\DBAL\Connection;

/** Lecture seule de la vidéo de règle d'un jeu (F17) : aucun appel externe, la table est alimentée par `app:videos:sync`. */
final class RuleVideoReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Vidéo affichable : rattachée (`auto` ou `manual`) et encore disponible chez YouTube.
     *
     * @return array{youtubeId: string, title: string}|null
     */
    public function forGame(int $gameId): ?array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT v.youtube_id, v.title FROM rule_video v JOIN rule_video_link l ON l.video_id = v.id
             WHERE l.game_id = ? AND v.available AND v.match_status IN ('auto', 'manual')
             ORDER BY v.published_at DESC, v.id DESC LIMIT 1",
            [$gameId],
        );

        return false === $row ? null : ['youtubeId' => (string) $row['youtube_id'], 'title' => (string) $row['title']];
    }
}
