<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Membres que l'on peut choisir comme invité dans « On joue à plusieurs ? » : un nom affiché saisi par le membre, sauf
 * refus explicite (`group_listing_refused`), jamais soi-même, comptes actifs seulement. Seuls l'identifiant et le nom
 * sortent : jamais l'e-mail, ni jeux, ni notes.
 */
class GroupMemberRepository
{
    public const SEARCH_LIMIT = 30;

    public function __construct(
        private readonly Connection $conn,
        private readonly ExplainerRepository $explainers,
    ) {
    }

    /** @return list<array{id: int, name: string}> */
    public function search(int $viewerId, string $query): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($query)), '\\%_').'%';
        $rows = $this->conn->fetchAllAssociative(
            'SELECT u.id, u.display_name FROM app_user u WHERE '.$this->listedCondition().' AND u.id <> ? AND LOWER(u.display_name) LIKE ?
             ORDER BY LOWER(u.display_name), u.id LIMIT '.self::SEARCH_LIMIT,
            [$viewerId, $like],
        );

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['display_name']], $rows);
    }

    /**
     * Les identifiants qui sont bien des membres proposables (pas soi-même) ; un doublon ou un inconnu fait baisser le compte.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function listedAmong(int $viewerId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return array_map('intval', $this->conn->fetchFirstColumn(
            'SELECT u.id FROM app_user u WHERE '.$this->listedCondition().' AND u.id <> ? AND u.id IN ('.implode(',', array_fill(0, \count($ids), '?')).')',
            [$viewerId, ...$ids],
        ));
    }

    /** @return array{displayName: ?string, refused: bool} */
    public function profile(int $userId): array
    {
        $row = $this->conn->fetchAssociative('SELECT display_name, group_listing_refused FROM app_user WHERE id = ?', [$userId]);

        return ['displayName' => $row['display_name'] ?? null, 'refused' => (bool) ($row['group_listing_refused'] ?? false)];
    }

    public function saveRefused(int $userId, bool $refused): void
    {
        $this->conn->executeStatement(
            'UPDATE app_user SET group_listing_refused = ? WHERE id = ?',
            [$refused, $userId],
            [ParameterType::BOOLEAN, ParameterType::INTEGER],
        );
    }

    public function saveDisplayName(int $userId, string $displayName): void
    {
        $this->conn->executeStatement(
            'UPDATE app_user SET display_name = ? WHERE id = ?',
            [$displayName, $userId],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    private function listedCondition(): string
    {
        return 'u.display_name IS NOT NULL AND NOT u.group_listing_refused AND '.$this->explainers->activeCondition();
    }
}
