<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Service\AudienceFamilies;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * F19 : jeux repères. Accès DBAL seulement ; ni nombre de possesseurs ni identifiant de membre ne sortent.
 */
class ReferenceGameRepository
{
    public const MAX = 24;
    public const FALLBACK_MAX = 12;
    public const FALLBACK_MIN_RESULTS = 3;

    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * La liste choisie par les animateurs, ou, à défaut, le repli calculé. Un jeu devenu extension n'y figure plus.
     *
     * @return list<array{id: int, name: string, image: string|null, families: list<string>, owned: bool, liked: bool}>
     */
    public function forUser(User $user): array
    {
        $ids = array_map('intval', $this->conn->fetchFirstColumn(
            'SELECT r.game_id FROM reference_game r JOIN game g ON g.id = r.game_id
             WHERE g.is_expansion = false ORDER BY r.position LIMIT '.self::MAX,
        ));
        if ([] === $ids) {
            $ids = $this->fallbackIds();
        }
        if ([] === $ids) {
            return [];
        }

        $rows = $this->conn->fetchAllAssociative(
            "SELECT g.id, g.name, COALESCE(g.edition_fr_image_url, g.image_url) AS image, g.audience_families,
                    EXISTS (SELECT 1 FROM user_game ug WHERE ug.user_id = :uid AND ug.game_id = g.id) AS owned,
                    EXISTS (SELECT 1 FROM game_feedback f WHERE f.user_id = :uid AND f.game_id = g.id AND f.verdict = 'played_liked') AS liked
             FROM game g WHERE g.id IN (:ids)",
            ['uid' => $user->getId(), 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
        $byId = [];
        foreach ($rows as $r) {
            $families = json_decode((string) $r['audience_families'], true);
            $byId[(int) $r['id']] = [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'image' => $r['image'],
                'families' => \is_array($families) ? array_values($families) : [],
                'owned' => (bool) $r['owned'],
                'liked' => (bool) $r['liked'],
            ];
        }

        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }

        return $out;
    }

    /**
     * Pour chacune des huit familles, le jeu de base le plus présent dans les ludothèques (au moins
     * `UserGameRepository::SUGGESTION_MIN_OWNERS` membres), un jeu par famille au plus et sans doublon.
     * Sous trois résultats, rien : le questionnaire n'est pas proposé.
     *
     * @return list<int>
     */
    private function fallbackIds(): array
    {
        $picked = [];
        foreach (array_keys(AudienceFamilies::LABELS) as $family) {
            if (\count($picked) >= self::FALLBACK_MAX) {
                break;
            }
            $id = $this->conn->fetchOne(
                'SELECT g.id FROM game g JOIN user_game ug ON ug.game_id = g.id
                 WHERE g.is_expansion = false AND jsonb_exists(g.audience_families::jsonb, :family)
                   AND g.id NOT IN (:picked)
                 GROUP BY g.id HAVING COUNT(DISTINCT ug.user_id) >= :min
                 ORDER BY COUNT(DISTINCT ug.user_id) DESC, g.id LIMIT 1',
                ['family' => $family, 'picked' => [] === $picked ? [0] : $picked, 'min' => UserGameRepository::SUGGESTION_MIN_OWNERS],
                ['picked' => ArrayParameterType::INTEGER],
            );
            if (false !== $id) {
                $picked[] = (int) $id;
            }
        }

        return \count($picked) >= self::FALLBACK_MIN_RESULTS ? $picked : [];
    }

    /**
     * Remplace toute la liste. Les identifiants sont déjà validés (jeux de base existants, sans doublon).
     *
     * @param list<int> $gameIds
     */
    public function replace(array $gameIds): void
    {
        $this->conn->transactional(function () use ($gameIds): void {
            $this->conn->executeStatement('DELETE FROM reference_game');
            foreach ($gameIds as $i => $id) {
                $this->conn->executeStatement('INSERT INTO reference_game (game_id, position) VALUES (?, ?)', [$id, $i + 1]);
            }
        });
    }

    /**
     * Identifiants qui ne sont pas des jeux de base existants.
     *
     * @param list<int> $gameIds
     *
     * @return list<int>
     */
    public function invalidIds(array $gameIds): array
    {
        if ([] === $gameIds) {
            return [];
        }
        $valid = array_map('intval', $this->conn->fetchFirstColumn(
            'SELECT id FROM game WHERE id IN (:ids) AND is_expansion = false',
            ['ids' => $gameIds],
            ['ids' => ArrayParameterType::INTEGER],
        ));

        return array_values(array_diff($gameIds, $valid));
    }
}
