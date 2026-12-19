<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Profil de goûts d'un membre (clés du profil, goûts déclarés, jeux aimés de « Pourquoi ce jeu ? ») gardé une heure :
 * l'accueil le relisait à chaque chargement alors qu'il ne change qu'à une écriture. Toute écriture qui le modifie
 * appelle `forget()` : retour, note, collection, partie, import, goûts déclarés (`UserPreferenceService::recompute`
 * couvre les quatre derniers). L'heure n'est qu'un filet si une écriture passait à côté.
 */
final class ProfileCache
{
    private const TTL = 3600;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /**
     * @param callable(): array<string, mixed> $compute
     *
     * @return array<string, mixed>
     */
    public function get(int $userId, callable $compute): array
    {
        return $this->cache->get($this->key($userId), static function (ItemInterface $item) use ($compute): array {
            $item->expiresAfter(self::TTL);

            return $compute();
        });
    }

    public function forget(int $userId): void
    {
        $this->cache->delete($this->key($userId));
    }

    private function key(int $userId): string
    {
        return 'member_profile_'.$userId;
    }
}
