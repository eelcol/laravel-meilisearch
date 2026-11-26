<?php

namespace Eelcol\LaravelMeilisearch\Exceptions;

use Throwable;

/**
 * Meilisearch answered with an error, see https://www.meilisearch.com/docs/reference/errors/error_codes
 */
class MeilisearchApiException extends MeilisearchException
{
    public function __construct(
        string $message = '',
        protected ?string $errorCode = null,
        protected ?string $errorType = null,
        protected ?string $errorLink = null,
        protected int $httpStatus = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    /**
     * Meilisearch error code, for example "invalid_search_filter".
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getErrorType(): ?string
    {
        return $this->errorType;
    }

    public function getErrorLink(): ?string
    {
        return $this->errorLink;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
