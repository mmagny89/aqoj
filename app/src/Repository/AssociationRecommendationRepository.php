<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Membership\RegistrationMode;
use App\Membership\RegistrationPolicy;
use Doctrine\DBAL\Connection;

/**
 * F22 : recommandations signées (table `association_recommendation`, hors mapping Doctrine).
 * L'e-mail du destinataire sert à trouver son compte puis s'oublie : il n'est ni stocké ni rendu.
 */
class AssociationRecommendationRepository
{
    public const VALIDITY_DAYS = 60;

    public function __construct(
        private readonly Connection $conn,
        private readonly RegistrationPolicy $policy,
    ) {
    }

    /** Identifiant du compte actif portant cet e-mail (sans casse), ou null : inconnu ou adhésion expirée. */
    public function activeRecipientId(string $email): ?int
    {
        $id = $this->conn->fetchOne(
            'SELECT u.id FROM app_user u WHERE LOWER(u.email) = LOWER(?) AND '.$this->activeCondition().' LIMIT 1',
            [$email],
        );

        return false === $id ? null : (int) $id;
    }

    /** Pose l'envoi, ou met à jour le mot et prolonge l'expiration si le même (jeu, destinataire) existe déjà. */
    public function send(int $gameId, User $author, ?int $recipientId, string $authorName, ?string $note): void
    {
        $conflict = null === $recipientId
            ? 'ON CONFLICT (game_id) WHERE recipient_id IS NULL'
            : 'ON CONFLICT (game_id, recipient_id) WHERE recipient_id IS NOT NULL';
        $this->conn->executeStatement(
            'INSERT INTO association_recommendation (game_id, author_id, recipient_id, author_name, note, created_at, expires_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW() + make_interval(days => '.self::VALIDITY_DAYS.'))
             '.$conflict.' DO UPDATE SET author_id = EXCLUDED.author_id, author_name = EXCLUDED.author_name, note = EXCLUDED.note,
                created_at = EXCLUDED.created_at, expires_at = EXCLUDED.expires_at',
            [$gameId, $author->getId(), $recipientId, $authorName, $note],
        );
    }

    /** Dernière signature de l'animateur, pour pré-remplir le formulaire. */
    public function lastAuthorName(User $author): ?string
    {
        $name = $this->conn->fetchOne(
            'SELECT author_name FROM association_recommendation WHERE author_id = ? ORDER BY created_at DESC, id DESC LIMIT 1',
            [$author->getId()],
        );

        return false === $name ? null : (string) $name;
    }

    /**
     * Envois non expirés de l'animateur, du plus récent au plus ancien. Jamais l'identité du destinataire :
     * seulement `all` (tous) ou `member` (un membre).
     *
     * @return list<array{id: int, game: array{id: int, name: string}, authorName: string, note: string|null, createdAt: string, target: string}>
     */
    public function sentBy(User $author): array
    {
        $rows = $this->conn->fetchAllAssociative(
            'SELECT r.id, r.game_id, g.name AS game_name, r.author_name, r.note, r.created_at, (r.recipient_id IS NULL) AS to_all
             FROM association_recommendation r JOIN game g ON g.id = r.game_id
             WHERE r.author_id = ? AND r.expires_at > NOW()
             ORDER BY r.created_at DESC, r.id DESC LIMIT 200',
            [$author->getId()],
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'game' => ['id' => (int) $r['game_id'], 'name' => (string) $r['game_name']],
            'authorName' => (string) $r['author_name'],
            'note' => $r['note'],
            'createdAt' => (new \DateTimeImmutable((string) $r['created_at']))->format(\DATE_ATOM),
            'target' => $r['to_all'] ? 'all' : 'member',
        ], $rows);
    }

    /** Retire l'envoi de l'auteur (ou de n'importe qui si `$any`). Faux si rien n'a été supprimé. */
    public function delete(int $id, User $by, bool $any): bool
    {
        return $this->conn->executeStatement(
            'DELETE FROM association_recommendation WHERE id = ?'.($any ? '' : ' AND author_id = ?'),
            $any ? [$id] : [$id, $by->getId()],
        ) > 0;
    }

    /** Supprime (ou compte, si `$dryRun`) les envois expirés. */
    public function purgeExpired(bool $dryRun = false): int
    {
        return (int) ($dryRun
            ? $this->conn->fetchOne('SELECT COUNT(*) FROM association_recommendation WHERE expires_at <= NOW()')
            : $this->conn->executeStatement('DELETE FROM association_recommendation WHERE expires_at <= NOW()'));
    }

    /**
     * « Actif » : hors mode `adhesion`, tout compte ; en mode `adhesion`, ceux que `User::requiresMembership()` ne ferme pas.
     * Même règle que `ExplainerRepository::activeCondition`, à tenir alignée.
     */
    private function activeCondition(): string
    {
        if (RegistrationMode::Adhesion !== $this->policy->mode()) {
            return 'TRUE';
        }

        return "NOT (u.role = 'member' AND NOT u.is_admin AND NOT u.membership_exempt AND (u.membership_number IS NULL OR u.membership_expired))";
    }
}
