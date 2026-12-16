<?php

declare(strict_types=1);

namespace App\Video;

use Doctrine\DBAL\Connection;

/**
 * Verrou de la synchronisation des vidéos, propre à YouTube : il ne bloque ni n'est bloqué par les tâches BGG
 * (autre API, autre quota). Verrou consultatif PostgreSQL, comme {@see \App\Service\BggJobLock}.
 */
class VideoJobLock
{
    private const NAME = 'youtube-api';

    private bool $held = false;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function acquire(): bool
    {
        if ($this->held) {
            return true;
        }

        $this->held = (bool) $this->connection->fetchOne('SELECT pg_try_advisory_lock(hashtext(?))', [self::NAME]);

        return $this->held;
    }

    public function release(): void
    {
        if ($this->held) {
            $this->connection->fetchOne('SELECT pg_advisory_unlock(hashtext(?))', [self::NAME]);
            $this->held = false;
        }
    }
}
