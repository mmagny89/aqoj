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
            "SELECT youtube_id, title FROM rule_video
             WHERE game_id = ? AND available AND match_status IN ('auto', 'manual')
             ORDER BY published_at DESC, id DESC LIMIT 1",
            [$gameId],
        );

        return false === $row ? null : ['youtubeId' => (string) $row['youtube_id'], 'title' => (string) $row['title']];
    }
}
