<?php

declare(strict_types=1);

namespace App\Video;

/** Échec de la YouTube Data API. Le message ne contient jamais la clé. */
final class YoutubeApiException extends \RuntimeException
{
    public const QUOTA = 'quota';
    public const KEY = 'cle';
    public const CONFIG = 'configuration';
    public const API = 'api';

    public function __construct(string $message, public readonly string $reason, int $httpStatus = 0)
    {
        parent::__construct($message, $httpStatus);
    }
}
