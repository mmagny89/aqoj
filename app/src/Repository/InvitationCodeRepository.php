<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InvitationCode;
use App\Enum\UserRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<InvitationCode> */
class InvitationCodeRepository extends ServiceEntityRepository
{
    /** Sans I, O, 0 ni 1 : un code se lit à voix haute et se recopie à la main. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LENGTH = 10;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InvitationCode::class);
    }

    /** Forme stockée : majuscules, sans espace ni tiret. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', $code));
    }

    /** XXXXX-XXXXX, pour l'affichage et la copie. */
    public static function format(string $code): string
    {
        return implode('-', str_split($code, (int) (self::LENGTH / 2)));
    }

    public function generateCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; ++$i) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
        } while (null !== $this->findOneBy(['code' => $code]));

        return $code;
    }

    /**
     * Consomme un usage du code, ou rien : un seul UPDATE, donc deux inscriptions simultanées sur le
     * dernier usage ne passent pas toutes les deux. À appeler dans la transaction qui crée le compte.
     *
     * @return array{id: int, role: UserRole, dispense: bool, animator: bool}|null null si le code est inconnu, expiré, révoqué ou épuisé
     */
    public function consume(string $code): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'UPDATE invitation_code SET used_count = used_count + 1
             WHERE code = :code AND revoked_at IS NULL AND used_count < max_uses
               AND (expires_at IS NULL OR expires_at > NOW())
             RETURNING id, role, dispense_adhesion, grants_animator',
            ['code' => self::normalize($code)],
        );

        return false === $row ? null : ['id' => (int) $row['id'], 'role' => UserRole::from($row['role']), 'dispense' => (bool) $row['dispense_adhesion'], 'animator' => (bool) $row['grants_animator']];
    }

    /**
     * Lecture sans effet : le code est-il utilisable maintenant, et dispense-t-il d'adhésion ? Sert à décider
     * s'il faut interroger edj avant d'ouvrir la transaction ; l'usage reste consommé par consume(), seul juge.
     *
     * @return array{dispense: bool}|null
     */
    public function usable(string $code): ?array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT dispense_adhesion FROM invitation_code
             WHERE code = :code AND revoked_at IS NULL AND used_count < max_uses
               AND (expires_at IS NULL OR expires_at > NOW())',
            ['code' => self::normalize($code)],
        );

        return false === $row ? null : ['dispense' => (bool) $row['dispense_adhesion']];
    }
}
