<?php

namespace Eelcol\LaravelMeilisearch\Exceptions;

use Throwable;

/**
 * Meilisearch did not answer in time. Either Meilisearch or a proxy in front of it answered with
 * a time-out status (408, 504 or 524), or no answer came within the configured time-out
 * (getHttpStatus() is then 0).
 */
class MeilisearchTimeout extends MeilisearchApiException
{
    public function __construct(
        string $message,
        int $httpStatus = 0,
        protected ?string $method = null,
        protected ?string $path = null,
        protected ?float $timeoutSeconds = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 'timeout', 'timeout', null, $httpStatus, $previous);
    }

    /**
     * True when no answer came at all within the configured time-out.
     */
    public function isClientTimeout(): bool
    {
        return $this->httpStatus === 0;
    }

    public function getMethod(): ?string
    {
        return $this->method;
    }

    public function getPath(): ?string
    {
        return $this->path;
    }

    /**
     * The time-out that was exceeded, in seconds: 'timeout' or 'connect_timeout' in config/meilisearch.php.
     */
    public function getTimeoutSeconds(): ?float
    {
        return $this->timeoutSeconds;
    }
}
