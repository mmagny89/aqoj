<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;

/** F29 : une note sur un jeu non possédé nourrit les goûts. */
final class UserPreferenceServiceTest extends ApiTestCase
{
    /** F29-S09 */
    public function testUnJeuNonPossedeNoteFavoriseSesFamilles(): void
    {
        $client = static::createClient();
        $token = $this->register($client, 'gouts-s09@example.test');
        $conn = static::getContainer()->get(Connection::class);
        $aime = $this->creerJeu('Zzup Aime', ['ambiance']);
        $bof = $this->creerJeu('Zzup Bof', ['enquete']);

        $classement = static fn (): array => json_decode((string) $conn->fetchOne(
            'SELECT ranked_families FROM user_preference WHERE user_id = (SELECT id FROM app_user WHERE email = ?)',
            ['gouts-s09@example.test'],
        ), true);

        // Notée 9 sans être possédée : sa famille monte. Notée 4 : la sienne ne gagne aucun point, elle reste derrière.
        $this->call($client, 'PUT', "/api/games/$aime/rating", ['rating' => 9], $token);
        $this->call($client, 'PUT', "/api/games/$bof/rating", ['rating' => 4], $token);
        self::assertSame(['ambiance', 'enquete'], $classement());
        // 6 (2 points) passe devant une famille notée 5 (aucun point).
        $this->call($client, 'PUT', "/api/games/$aime/rating", ['rating' => 5], $token);
        $this->call($client, 'PUT', "/api/games/$bof/rating", ['rating' => 6], $token);
        self::assertSame(['enquete', 'ambiance'], $classement());
        // Le jeu noté n'entre pas dans la ludothèque.
        self::assertSame(0, (int) $conn->fetchOne('SELECT COUNT(*) FROM user_game'));

        // La suppression recalcule aussi les goûts : sans note, la famille n'a plus de points.
        $this->call($client, 'DELETE', "/api/games/$bof/rating", token: $token);
        self::assertSame(['ambiance'], $classement());
    }

    /** @param list<string> $familles */
    private function creerJeu(string $nom, array $familles): int
    {
        $conn = static::getContainer()->get(Connection::class);
        $conn->executeStatement(
            "INSERT INTO game (bgg_id, name, min_players, max_players, playing_time, complexity, categories, mechanics,
                               year_published, users_rated, is_expansion, action_verbs, audience_families, created_at)
             VALUES (?, ?, 2, 4, 30, 2, '[]', '[]', 2020, 500, false, '[]', ?, NOW())",
            ['zzup'.md5($nom), $nom, json_encode($familles)],
        );

        return (int) $conn->lastInsertId();
    }
}
