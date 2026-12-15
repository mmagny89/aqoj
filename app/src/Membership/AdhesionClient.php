<?php

declare(strict_types=1);

namespace App\Membership;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de la vérification d'adhésion d'edj (F10), de serveur à serveur. Deux appels : `verify` (inscription ou
 * rattachement : numéro et e-mail) et `status` (revérification nocturne, F12 : numéro seul).
 *
 * Contrat : POST {EDJ_URL}/api/aqoj/adhesion/{verifier|statut}, corps JSON `{numero, email}` ou `{numero}`, en-têtes
 * `X-Aqoj-Horodatage` (secondes) et `X-Aqoj-Signature` = HMAC-SHA256 de « horodatage, saut de ligne, corps »
 * avec AQOJ_PARTAGE_SECRET. Réponse 200 `{actif, jusqu_au}`.
 *
 * Tout ce qui n'est pas un 200 lisible (404 secret absent côté edj, 401, 429, 400, 5xx, délai dépassé, JSON
 * faux) est une indisponibilité : le compte n'est pas créé. Le corps envoyé et la réponse ne sont jamais
 * journalisés, ni inclus dans une exception.
 */
class AdhesionClient
{
    private const PATH_VERIFY = '/api/aqoj/adhesion/verifier';
    private const PATH_STATUS = '/api/aqoj/adhesion/statut';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'EDJ_URL')]
        private readonly string $baseUrl,
        #[Autowire(env: 'AQOJ_PARTAGE_SECRET')]
        private readonly string $secret,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return \DateTimeImmutable|null fin de la saison couverte (jour inclus), ou null si l'adhésion n'est pas à jour
     *
     * @throws AdhesionUnavailableException
     */
    public function verify(string $number, string $email, ?\DateTimeImmutable $today = null): ?\DateTimeImmutable
    {
        return $this->call(self::PATH_VERIFY, ['numero' => $number, 'email' => $email], $today);
    }

    /**
     * Statut d'une adhésion connue, par son numéro seul (revérification nocturne).
     *
     * @return \DateTimeImmutable|null fin de la saison couverte (jour inclus), ou null si l'adhésion n'est pas à jour
     *
     * @throws AdhesionUnavailableException
     */
    public function status(string $number, ?\DateTimeImmutable $today = null): ?\DateTimeImmutable
    {
        return $this->call(self::PATH_STATUS, ['numero' => $number], $today);
    }

    /**
     * @param array<string, string> $payload
     *
     * @throws AdhesionUnavailableException
     */
    private function call(string $path, array $payload, ?\DateTimeImmutable $today): ?\DateTimeImmutable
    {
        if ('' === trim($this->baseUrl) || '' === $this->secret) {
            $this->logger->error("Vérification d'adhésion non configurée (EDJ_URL ou AQOJ_PARTAGE_SECRET vide).");

            throw new AdhesionUnavailableException('Vérification non configurée.');
        }

        $body = json_encode($payload, \JSON_THROW_ON_ERROR);
        $timestamp = (string) time();

        try {
            $response = $this->httpClient->request('POST', rtrim($this->baseUrl, '/').$path, [
                'body' => $body,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-Aqoj-Horodatage' => $timestamp,
                    'X-Aqoj-Signature' => hash_hmac('sha256', $timestamp."\n".$body, $this->secret),
                ],
                'timeout' => 5.0,
                'max_duration' => 8.0,
            ]);

            $status = $response->getStatusCode();
            if (200 !== $status) {
                $this->logger->warning("Vérification d'adhésion : edj a répondu {status}.", ['status' => $status]);

                throw new AdhesionUnavailableException('Réponse inattendue.');
            }

            $data = json_decode($response->getContent(false), true, 8, \JSON_THROW_ON_ERROR);
        } catch (AdhesionUnavailableException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Ni le message ni l'exception d'origine ne suivent : ils peuvent citer l'adresse appelée.
            $this->logger->warning("Vérification d'adhésion : edj injoignable ({type}).", ['type' => $e::class]);

            throw new AdhesionUnavailableException('edj injoignable.');
        }

        if (!\is_array($data) || !\is_bool($data['actif'] ?? null)) {
            $this->logger->warning("Vérification d'adhésion : réponse d'edj illisible.");

            throw new AdhesionUnavailableException('Réponse illisible.');
        }
        if (false === $data['actif']) {
            return null;
        }

        $until = \is_string($data['jusqu_au'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $data['jusqu_au']) : false;
        if (false === $until || $until->format('Y-m-d') !== $data['jusqu_au']) {
            $this->logger->warning("Vérification d'adhésion : date de fin illisible.");

            throw new AdhesionUnavailableException('Date illisible.');
        }

        // Une saison déjà terminée n'ouvre rien, quoi qu'en dise la réponse.
        return $until >= ($today ?? new \DateTimeImmutable('today')) ? $until : null;
    }
}
