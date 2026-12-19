<?php

declare(strict_types=1);

namespace App\MyLudo;

use Doctrine\DBAL\Connection;

/**
 * Rapproche les lignes d'un export MyLudo du catalogue (jeux BGG). MyLudo ne fournit aucun identifiant BGG :
 * on compare les titres (sans accents, casse ni ponctuation) à `name` (titre français quand il est connu)
 * et à `name_original` (titre BGG), puis l'année d'édition départage.
 *
 * Un rapprochement n'est automatique que s'il est sans doute possible ; sinon l'utilisateur tranche.
 *   - matched   : un seul candidat, ou un seul dont l'année est celle de l'édition ;
 *   - ambiguous : plusieurs candidats plausibles, du plus proche au plus lointain ;
 *   - unmatched : aucun candidat.
 */
final class Matcher
{
    private const MAX_CANDIDATES = 40;
    private const MIN_SUBTITLE_KEY = 8;

    private ?\Transliterator $transliterator = null;

    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * @param list<array<string, mixed>> $rows lignes de {@see CsvParser}
     *
     * @return list<array<string, mixed>> les mêmes lignes, avec `status` et `game` ou `candidates`
     */
    public function match(array $rows): array
    {
        $keysByRow = [];
        $allKeys = [];
        foreach ($rows as $row) {
            $keys = $this->keysFor($row['title'], $row['subtitle']);
            $keysByRow[$row['index']] = $keys;
            array_push($allKeys, ...$keys);
        }

        $byKey = $this->fetchByKey(array_values(array_unique($allKeys)));

        $result = [];
        foreach ($rows as $row) {
            $result[] = $row + $this->classify($row, $keysByRow[$row['index']], $byKey);
        }

        $result = $this->bySubtitle($result, $keysByRow);
        $result = $this->byPrefixSuffix($result);

        return $this->byAltName($result, $keysByRow);
    }

    /**
     * Dernier recours pour une ligne sans rien : MyLudo donne parfois seulement le sous-titre d'un titre BGG
     * (« En eaux troubles » pour « Scène de crime 3: En Eaux Troubles »). Un jeu dont la partie après « : » ou « - »
     * égale le titre est proposé, jamais choisi d'office. Titres trop courts écartés : trop de faux amis.
     *
     * @param list<array<string, mixed>>  $result
     * @param array<int, list<string>>    $keysByRow
     *
     * @return list<array<string, mixed>>
     */
    private function bySubtitle(array $result, array $keysByRow): array
    {
        $wanted = [];
        foreach ($result as $row) {
            if ('unmatched' === $row['status']) {
                foreach ($keysByRow[$row['index']] as $key) {
                    if (\strlen($key) >= self::MIN_SUBTITLE_KEY) {
                        $wanted[$key] = true;
                    }
                }
            }
        }
        if ([] === $wanted) {
            return $result;
        }

        $joined = implode(',', array_keys($wanted));
        $found = $this->conn->fetchAllAssociative(
            "SELECT * FROM (
                 SELECT g.id, g.name, g.name_original, g.year_published, g.rating_bgg, g.users_rated, g.is_expansion, g.image_url, g.edition_fr_image_url,
                        regexp_replace(regexp_replace(unaccent(lower(CASE WHEN g.name LIKE '%:%' THEN regexp_replace(g.name, '^[^:]*:\s*', '') WHEN g.name LIKE '% - %' THEN regexp_replace(g.name, '^.*? - ', '') END)), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS name_sub,
                        regexp_replace(regexp_replace(unaccent(lower(CASE WHEN g.name_original LIKE '%:%' THEN regexp_replace(g.name_original, '^[^:]*:\s*', '') WHEN g.name_original LIKE '% - %' THEN regexp_replace(g.name_original, '^.*? - ', '') END)), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS original_sub
                 FROM game g
                 WHERE g.name LIKE '%:%' OR g.name LIKE '% - %' OR g.name_original LIKE '%:%' OR g.name_original LIKE '% - %'
             ) s
             WHERE s.name_sub = ANY(string_to_array(?, ',')) OR s.original_sub = ANY(string_to_array(?, ','))",
            [$joined, $joined],
        );

        return $this->propose($result, $keysByRow, $found, ['name_sub', 'original_sub']);
    }

    /**
     * Encore rien : on essaie les noms alternatifs BGG (`game.alt_names`, autres langues, anciens titres). Même règle
     * que le sous-titre : proposé, jamais choisi d'office.
     *
     * @param list<array<string, mixed>> $result
     * @param array<int, list<string>>   $keysByRow
     *
     * @return list<array<string, mixed>>
     */
    private function byAltName(array $result, array $keysByRow): array
    {
        $wanted = [];
        foreach ($result as $row) {
            if ('unmatched' === $row['status']) {
                foreach ($keysByRow[$row['index']] as $key) {
                    if (\strlen($key) >= self::MIN_SUBTITLE_KEY) {
                        $wanted[$key] = true;
                    }
                }
            }
        }
        if ([] === $wanted) {
            return $result;
        }

        $joined = implode(',', array_keys($wanted));
        $found = $this->conn->fetchAllAssociative(
            "SELECT g.id, g.name, g.name_original, g.year_published, g.rating_bgg, g.users_rated, g.is_expansion, g.image_url, g.edition_fr_image_url, k.alt_key
             FROM game g
             CROSS JOIN LATERAL (
                 SELECT regexp_replace(regexp_replace(unaccent(lower(a)), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS alt_key
                 FROM jsonb_array_elements_text(g.alt_names) a
             ) k
             WHERE g.alt_names <> '[]'::jsonb AND k.alt_key = ANY(string_to_array(?, ','))",
            [$joined],
        );

        return $this->propose($result, $keysByRow, $found, ['alt_key']);
    }

    /**
     * Propose, aux lignes encore sans rien, les jeux dont l'une des clés `$columns` égale une de leurs clés de titre.
     *
     * @param list<array<string, mixed>>       $result
     * @param array<int, list<string>>         $keysByRow
     * @param list<array<string, mixed>>       $found
     * @param list<string>                     $columns
     *
     * @return list<array<string, mixed>>
     */
    private function propose(array $result, array $keysByRow, array $found, array $columns): array
    {
        foreach ($result as $i => $row) {
            if ('unmatched' !== $row['status']) {
                continue;
            }
            $keys = array_flip($keysByRow[$row['index']]);
            $candidates = [];
            foreach ($found as $r) {
                foreach ($columns as $column) {
                    if (isset($keys[$r[$column]])) {
                        $candidates[$r['id']] = $this->shape($r);
                        break;
                    }
                }
            }
            $suggested = $this->suggest($row, array_values($candidates));
            if (null !== $suggested) {
                $result[$i] = $suggested;
            }
        }

        return $result;
    }

    /**
     * Ligne `ambiguous` à partir de candidats de repli : année plausible, jeux du même type d'abord, puis les plus votés.
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $candidates
     *
     * @return array<string, mixed>|null null si aucun candidat ne tient
     */
    private function suggest(array $row, array $candidates): ?array
    {
        $edition = $row['year'];
        $candidates = array_values(array_filter(
            $candidates,
            static fn (array $g) => null === $edition || null === $g['yearPublished'] || $g['yearPublished'] <= $edition + 1,
        ));
        if ([] === $candidates) {
            return null;
        }
        usort($candidates, static fn (array $a, array $b): int => [$a['isExpansion'] === $row['isExpansion'] ? 0 : 1, -($a['usersRated'] ?? 0)] <=> [$b['isExpansion'] === $row['isExpansion'] ? 0 : 1, -($b['usersRated'] ?? 0)]);

        return ['status' => 'ambiguous', 'candidates' => \array_slice($candidates, 0, self::MAX_CANDIDATES)] + $row;
    }

    /**
     * Titre qui n'a qu'une partie commune avec BGG : « Sherlock Holmes - Jack l'Eventreur & West End » pour
     * « Sherlock Holmes: Détective Conseil – Jack l'Eventreur et West End ». Un jeu dont le titre commence comme la
     * première partie (avant « : » ou « - », ou le titre quand MyLudo a un sous-titre) et finit comme la seconde est proposé.
     * Au plus 150 lignes par analyse.
     *
     * @param list<array<string, mixed>> $result
     *
     * @return list<array<string, mixed>>
     */
    private function byPrefixSuffix(array $result): array
    {
        $pairs = [];
        $done = 0;
        foreach ($result as $row) {
            if ('unmatched' !== $row['status'] || ++$done > 150) {
                continue;
            }
            $title = trim((string) $row['title']);
            $subtitle = trim((string) $row['subtitle']);
            if ('' === $subtitle && 1 === preg_match('/^(.+?)(?:\s+[-–—]\s+|\s*:\s+)(.+)$/u', $title, $m)) {
                [$title, $subtitle] = [$m[1], $m[2]];
            }
            $prefix = $this->key($title);
            if ('' === $subtitle || \strlen($prefix) < 4) {
                continue;
            }
            foreach ($this->keysFor($subtitle, '') as $suffix) {
                if (\strlen($suffix) >= self::MIN_SUBTITLE_KEY) {
                    $pairs[] = [$prefix, $suffix, (int) $row['index']];
                }
            }
        }
        if ([] === $pairs) {
            return $result;
        }

        $found = $this->conn->fetchAllAssociative(
            "WITH k AS MATERIALIZED (
                 SELECT g.id, g.name, g.name_original, g.year_published, g.rating_bgg, g.users_rated, g.is_expansion, g.image_url, g.edition_fr_image_url,
                        regexp_replace(regexp_replace(unaccent(lower(g.name)), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS name_key,
                        regexp_replace(regexp_replace(unaccent(lower(COALESCE(g.name_original, ''))), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS original_key
                 FROM game g
             )
             SELECT k.*, v.i AS row_index
             FROM k
             JOIN unnest(string_to_array(?, '|'), string_to_array(?, '|'), string_to_array(?, '|')) AS v(p, s, i)
               ON (k.name_key LIKE v.p || '%' AND k.name_key LIKE '%' || v.s)
               OR (k.original_key LIKE v.p || '%' AND k.original_key LIKE '%' || v.s)",
            [
                implode('|', array_column($pairs, 0)),
                implode('|', array_column($pairs, 1)),
                implode('|', array_column($pairs, 2)),
            ],
        );

        $byRow = [];
        foreach ($found as $r) {
            $byRow[(int) $r['row_index']][$r['id']] = $this->shape($r);
        }
        foreach ($result as $i => $row) {
            $suggested = 'unmatched' === $row['status'] && isset($byRow[$row['index']]) ? $this->suggest($row, array_values($byRow[$row['index']])) : null;
            if (null !== $suggested) {
                $result[$i] = $suggested;
            }
        }

        return $result;
    }

    /**
     * @param list<string>                              $keys
     * @param array<string, list<array<string, mixed>>> $byKey
     *
     * @return array<string, mixed>
     */
    private function classify(array $row, array $keys, array $byKey): array
    {
        $candidates = [];
        // Le titre complet (avec sous-titre) prime ; le titre seul ne sert que s'il n'a rien donné.
        foreach ($keys as $key) {
            $found = array_filter($byKey[$key] ?? [], static fn (array $g) => $g['isExpansion'] === $row['isExpansion']);
            if ([] !== $found) {
                $candidates = $found;
                break;
            }
        }

        // Le type de MyLudo (jeu, extension, promo…) ne colle pas toujours à celui de BGG : à défaut, on propose les
        // jeux de l'autre type, mais jamais d'office, le joueur confirme.
        $otherType = false;
        if ([] === $candidates) {
            foreach ($keys as $key) {
                $found = $byKey[$key] ?? [];
                if ([] !== $found) {
                    $candidates = $found;
                    $otherType = true;
                    break;
                }
            }
        }

        $edition = $row['year'];
        // Une édition ne peut pas précéder le jeu : un candidat paru plus tard n'est pas plausible.
        $plausible = array_values(array_filter(
            $candidates,
            static fn (array $g) => null === $edition || null === $g['yearPublished'] || $g['yearPublished'] <= $edition + 1,
        ));
        if ([] === $plausible) {
            return ['status' => 'unmatched'];
        }

        usort($plausible, static function (array $a, array $b) use ($edition): int {
            $distance = static fn (array $g) => null !== $edition && null !== $g['yearPublished'] ? abs($edition - $g['yearPublished']) : 999;

            return [$distance($a), -($a['usersRated'] ?? 0)] <=> [$distance($b), -($b['usersRated'] ?? 0)];
        });

        $sameYear = array_values(array_filter($plausible, static fn (array $g) => null !== $edition && $g['yearPublished'] === $edition));
        if ($otherType) {
            return ['status' => 'ambiguous', 'candidates' => \array_slice($plausible, 0, self::MAX_CANDIDATES)];
        }
        if (1 === \count($plausible)) {
            return ['status' => 'matched', 'game' => $plausible[0]];
        }
        if (1 === \count($sameYear)) {
            return ['status' => 'matched', 'game' => $sameYear[0]];
        }

        return ['status' => 'ambiguous', 'candidates' => \array_slice($plausible, 0, self::MAX_CANDIDATES)];
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, list<array<string, mixed>>> clé de titre => jeux
     */
    private function fetchByKey(array $keys): array
    {
        if ([] === $keys) {
            return [];
        }

        // Les clés ne contiennent que [a-z0-9] : on les passe jointes par une virgule, en un seul paramètre.
        $joined = implode(',', $keys);
        $rows = $this->conn->fetchAllAssociative(
            "SELECT * FROM (
                 SELECT g.id, g.name, g.name_original, g.year_published, g.rating_bgg, g.users_rated, g.is_expansion, g.image_url, g.edition_fr_image_url,
                        regexp_replace(regexp_replace(unaccent(lower(g.name)), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS name_key,
                        regexp_replace(regexp_replace(unaccent(lower(COALESCE(g.name_original, ''))), '\\m(extension|expansion|erweiterung)\\M', ' ', 'g'), '[^a-z0-9]+', '', 'g') AS original_key
                 FROM game g
             ) s
             WHERE s.name_key = ANY(string_to_array(?, ',')) OR s.original_key = ANY(string_to_array(?, ','))",
            [$joined, $joined],
        );

        $wanted = array_flip($keys);
        $byKey = [];
        foreach ($rows as $r) {
            $game = $this->shape($r);
            foreach ([$r['name_key'], $r['original_key']] as $key) {
                if (isset($wanted[$key])) {
                    $byKey[$key][$game['id']] = $game;
                }
            }
        }

        return array_map('array_values', $byKey);
    }

    /**
     * Clés de recherche d'un titre, de la plus précise à la plus large : titre et sous-titre, titre seul, puis les
     * mêmes sans parenthèses (« Catan (2e édition) ») et avec « & », « et » et « and » permutés. Les signes (« : », « - »…) ne comptent
     * déjà pas dans {@see key()}.
     *
     * @return list<string>
     */
    private function keysFor(string $title, string $subtitle): array
    {
        $forms = [$title.' '.$subtitle, $title];
        foreach ([$title.' '.$subtitle, $title] as $form) {
            $plain = trim((string) preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', $form));
            if ($plain !== $form) {
                $forms[] = $plain;
            }
        }
        // « & », « et » et « and » s'écrivent l'un pour l'autre d'une source à l'autre : on essaie chaque écriture.
        foreach ($forms as $form) {
            if (str_contains($form, '&')) {
                $forms[] = str_replace('&', ' and ', $form);
                $forms[] = str_replace('&', ' et ', $form);
            }
            if (1 === preg_match('/\s(et|and)\s/iu', $form)) {
                $forms[] = (string) preg_replace('/\s(et|and)\s/iu', ' ', $form);
                $forms[] = (string) preg_replace('/\s(et|and)\s/iu', ' and ', $form);
                $forms[] = (string) preg_replace('/\s(et|and)\s/iu', ' et ', $form);
            }
        }

        return array_values(array_filter(array_unique(array_map($this->key(...), $forms))));
    }

    /**
     * Fiches courtes de jeux connus par leur identifiant (rapprochements mémorisés).
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>> id => jeu, sans les identifiants inconnus
     */
    public function gamesByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $rows = $this->conn->fetchAllAssociative(
            'SELECT g.id, g.name, g.name_original, g.year_published, g.rating_bgg, g.users_rated, g.is_expansion, g.image_url, g.edition_fr_image_url
             FROM game g WHERE g.id IN ('.implode(',', array_fill(0, \count($ids), '?')).')',
            array_values($ids),
        );
        $games = [];
        foreach ($rows as $r) {
            $games[(int) $r['id']] = $this->shape($r);
        }

        return $games;
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function shape(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'nameOriginal' => $r['name_original'],
            'yearPublished' => null !== $r['year_published'] && (int) $r['year_published'] > 0 ? (int) $r['year_published'] : null,
            'ratingBgg' => null !== $r['rating_bgg'] ? (float) $r['rating_bgg'] : null,
            'usersRated' => null !== $r['users_rated'] ? (int) $r['users_rated'] : null,
            'isExpansion' => (bool) $r['is_expansion'],
            'imageUrl' => $r['image_url'],
            'editionFrImageUrl' => $r['edition_fr_image_url'],
        ];
    }

    /** Même normalisation que le SQL : sans accents, en minuscules, sans « extension », lettres et chiffres seulement. */
    private function key(string $title): string
    {
        $this->transliterator ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $ascii = $this->transliterator?->transliterate($title) ?? mb_strtolower($title);

        // « Extension » / « Expansion » : MyLudo et BGG ne le mettent pas toujours (« Wingspan - Europe », « Wingspan: Extension Europe »).
        $ascii = preg_replace('/\b(extension|expansion|erweiterung)\b/', ' ', $ascii) ?? $ascii;

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }
}
