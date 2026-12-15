<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Recalcule, pour tous les jeux et par lots, verbes, attributs et familles grand public (F05, F01).
 * Rejouable : une ligne dont les valeurs calculées sont déjà celles de la base n'est pas réécrite.
 * Les anciennes colonnes (`mechanic_families`, `detected_engines`) suivent jusqu'à F06.
 */
class TaxonomyRecomputer
{
    private const READ = 'SELECT id, categories, mechanics, min_age, max_players, best_players, playing_time, complexity,
            action_verbs, is_solo, is_campaign, audience_families, mechanic_families, detected_engines
        FROM game WHERE id > ? ORDER BY id ASC LIMIT ?';

    public function __construct(
        private readonly Connection $connection,
        private readonly ActionVerbResolver $resolver,
    ) {
    }

    /**
     * @param ?callable(int): void $onBatch reçoit le nombre de jeux lus dans le lot
     *
     * @return array{scanned: int, updated: int}
     */
    public function recomputeAll(int $batchSize = 200, ?callable $onBatch = null): array
    {
        $batchSize = max(1, $batchSize);
        $this->resolver->invalidateCache();

        $lastId = 0;
        $scanned = 0;
        $updated = 0;

        while (true) {
            $rows = $this->connection->fetchAllAssociative(self::READ, [$lastId, $batchSize]);
            if ([] === $rows) {
                break;
            }

            $changed = [];
            foreach ($rows as $row) {
                $new = $this->resolver->classify(
                    $this->list($row['categories']),
                    $this->list($row['mechanics']),
                    null === $row['min_age'] ? null : (int) $row['min_age'],
                    (int) $row['max_players'],
                    null === $row['best_players'] ? null : $this->list($row['best_players']),
                    (int) $row['playing_time'],
                    (float) $row['complexity'],
                );

                $same = $this->list($row['action_verbs']) === $new['verbs']
                    && (bool) $row['is_solo'] === $new['solo']
                    && (bool) $row['is_campaign'] === $new['campagne']
                    && $this->list($row['audience_families']) === $new['audience']
                    && $this->list($row['mechanic_families']) === $new['families']
                    && $this->list($row['detected_engines']) === $new['detectedEngines'];
                if (!$same) {
                    $changed[] = [(int) $row['id'], $new];
                }
            }

            if ([] !== $changed) {
                $this->write($changed);
            }

            $lastId = (int) end($rows)['id'];
            $scanned += \count($rows);
            $updated += \count($changed);
            if (null !== $onBatch) {
                $onBatch(\count($rows));
            }
        }

        return ['scanned' => $scanned, 'updated' => $updated];
    }

    /** @param list<array{0: int, 1: array<string, mixed>}> $changed */
    private function write(array $changed): void
    {
        $values = [];
        $params = [];
        foreach ($changed as [$id, $new]) {
            $values[] = '(?::int, ?::jsonb, ?::boolean, ?::boolean, ?::jsonb, ?::jsonb, ?::jsonb)';
            array_push(
                $params,
                $id,
                json_encode($new['verbs']),
                $new['solo'] ? 'true' : 'false',
                $new['campagne'] ? 'true' : 'false',
                json_encode($new['audience']),
                json_encode($new['families']),
                json_encode($new['detectedEngines']),
            );
        }

        $this->connection->executeStatement(
            'UPDATE game g SET action_verbs = v.verbs, is_solo = v.solo, is_campaign = v.campaign,
                audience_families = v.audience, mechanic_families = v.families, detected_engines = v.engines
            FROM (VALUES '.implode(', ', $values).') AS v(id, verbs, solo, campaign, audience, families, engines)
            WHERE g.id = v.id',
            $params,
        );
    }

    /** @return list<mixed> */
    private function list(mixed $json): array
    {
        $decoded = \is_string($json) ? json_decode($json, true) : $json;

        return \is_array($decoded) ? array_values($decoded) : [];
    }
}
