<?php

declare(strict_types=1);

namespace App\Video;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Seul appelant de la YouTube Data API (`playlistItems.list`, 50 par page). Jamais appelé pendant la requête
 * d'un joueur : seule la commande `app:videos:sync` s'en sert, sous le verrou de {@see VideoJobLock}.
 *
 * La clé voyage dans l'en-tête `x-goog-api-key`, pas dans l'URL : aucune exception de transport ne peut la citer.
 * Par précaution, tout message sortant est aussi expurgé de la clé.
 */
class YoutubePlaylistClient
{
    private const ENDPOINT = 'https://www.googleapis.com/youtube/v3/playlistItems';
    private const PAGE_SIZE = 50;

    /** Titres que YouTube donne à une vidéo supprimée ou privée. */
    private const UNAVAILABLE_TITLES = ['Deleted video', 'Private video'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire(env: 'YOUTUBE_API_KEY')]
        private readonly string $apiKey,
        #[Autowire(env: 'LUDOCHRONO_PLAYLIST_ID')]
        private readonly string $playlistId,
        /** Pause entre deux pages, en millisecondes : la cadence reste mesurée. */
        private readonly int $pauseMs = 500,
    ) {
    }

    /**
     * Toute la playlist, page après page.
     *
     * @return list<array{youtube_id: string, title: string, published_at: \DateTimeImmutable|null, available: bool}>
     *
     * @throws YoutubeApiException au premier échec : l'appelant n'a alors rien reçu de partiel
     */
    public function fetchAll(): array
    {
        if ('' === $this->apiKey || '' === $this->playlistId) {
            throw new YoutubeApiException('YOUTUBE_API_KEY ou LUDOCHRONO_PLAYLIST_ID non renseignée.', YoutubeApiException::CONFIG);
        }

        $items = [];
        $pageToken = null;
        do {
            if (null !== $pageToken && $this->pauseMs > 0) {
                usleep($this->pauseMs * 1000);
            }
            $page = $this->fetchPage($pageToken);
            foreach ($page['items'] as $item) {
                $items[] = $item;
            }
            $pageToken = $page['next'];
        } while (null !== $pageToken);

        return $items;
    }

    /**
     * @return array{items: list<array{youtube_id: string, title: string, published_at: \DateTimeImmutable|null, available: bool}>, next: string|null}
     */
    private function fetchPage(?string $pageToken): array
    {
        $query = ['part' => 'snippet,contentDetails', 'playlistId' => $this->playlistId, 'maxResults' => self::PAGE_SIZE];
        if (null !== $pageToken) {
            $query['pageToken'] = $pageToken;
        }

        try {
            $response = $this->httpClient->request('GET', self::ENDPOINT, [
                'query' => $query,
                'headers' => ['x-goog-api-key' => $this->apiKey, 'Accept' => 'application/json'],
                'timeout' => 20,
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface|\JsonException $e) {
            throw new YoutubeApiException('YouTube injoignable ou réponse illisible : '.$this->scrub($e->getMessage()), YoutubeApiException::API);
        }

        if ($status >= 400) {
            throw $this->failure($status, $data);
        }
        if (!isset($data['items']) || !\is_array($data['items'])) {
            throw new YoutubeApiException('Réponse YouTube inattendue.', YoutubeApiException::API, $status);
        }

        $items = [];
        foreach ($data['items'] as $raw) {
            $id = $raw['contentDetails']['videoId'] ?? $raw['snippet']['resourceId']['videoId'] ?? null;
            if (!\is_string($id) || '' === $id) {
                continue;
            }
            $title = (string) ($raw['snippet']['title'] ?? '');
            $published = $raw['contentDetails']['videoPublishedAt'] ?? null;
            $items[] = [
                'youtube_id' => $id,
                'title' => $title,
                'published_at' => \is_string($published) ? new \DateTimeImmutable($published) : null,
                'available' => null !== $published && !\in_array($title, self::UNAVAILABLE_TITLES, true),
            ];
        }

        $next = $data['nextPageToken'] ?? null;

        return ['items' => $items, 'next' => \is_string($next) && '' !== $next ? $next : null];
    }

    /** @param array<mixed> $data */
    private function failure(int $status, array $data): YoutubeApiException
    {
        $reason = '';
        $errors = $data['error']['errors'] ?? [];
        if (\is_array($errors) && isset($errors[0]['reason']) && \is_string($errors[0]['reason'])) {
            $reason = $errors[0]['reason'];
        }

        if (\in_array($reason, ['quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'], true)) {
            return new YoutubeApiException(\sprintf('Quota YouTube dépassé (HTTP %d, %s).', $status, $reason), YoutubeApiException::QUOTA, $status);
        }
        if (401 === $status || \in_array($reason, ['keyInvalid', 'keyExpired', 'accessNotConfigured', 'ipRefererBlocked', 'forbidden'], true) || (400 === $status && str_contains($reason, 'key'))) {
            return new YoutubeApiException(\sprintf('Clé YouTube refusée (HTTP %d%s).', $status, '' !== $reason ? ', '.$reason : ''), YoutubeApiException::KEY, $status);
        }

        return new YoutubeApiException(\sprintf('YouTube a répondu HTTP %d%s.', $status, '' !== $reason ? ' ('.$reason.')' : ''), YoutubeApiException::API, $status);
    }

    private function scrub(string $message): string
    {
        return '' === $this->apiKey ? $message : str_replace($this->apiKey, '[clé]', $message);
    }
}
