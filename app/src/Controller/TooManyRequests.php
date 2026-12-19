<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\RateLimiter\RateLimit;

/** Réponse 429 d'une route plafonnée par membre, avec le délai avant le prochain essai. */
trait TooManyRequests
{
    private function tooManyRequests(RateLimit $limit, string $message): JsonResponse
    {
        return $this->json(
            ['error' => $message],
            429,
            ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
        );
    }
}
