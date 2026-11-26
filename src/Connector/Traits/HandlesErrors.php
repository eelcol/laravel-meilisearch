<?php

namespace Eelcol\LaravelMeilisearch\Connector\Traits;

use Eelcol\LaravelMeilisearch\Exceptions\DocumentNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\IndexAlreadyExists;
use Eelcol\LaravelMeilisearch\Exceptions\IndexNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Exceptions\MissingDocumentId;

trait HandlesErrors
{
    /**
     * Throw an exception for the error codes this package has a dedicated exception for.
     *
     * @throws MissingDocumentId
     * @throws IndexNotFound
     * @throws IndexAlreadyExists
     */
    public function checkForErrors(): void
    {
        if (
            $this->isErrorIndexAlreadyExists()
            || $this->isErrorIndexNotFound()
            || $this->isErrorMissingDocumentId()
        ) {
            throw $this->toException();
        }
    }

    /**
     * Convert the error to the most specific exception available.
     */
    public function toException(int $httpStatus = 0): MeilisearchApiException
    {
        $class = match ($this->getErrorCode()) {
            'index_already_exists' => IndexAlreadyExists::class,
            'index_not_found' => IndexNotFound::class,
            'missing_document_id' => MissingDocumentId::class,
            'document_not_found' => DocumentNotFound::class,
            default => MeilisearchApiException::class,
        };

        $error = $this->getError() ?? [];

        return new $class(
            $error['message'] ?? 'Unknown Meilisearch error',
            $error['code'] ?? null,
            $error['type'] ?? null,
            $error['link'] ?? null,
            $httpStatus
        );
    }

    public function hasError(): bool
    {
        return !is_null($this->getError());
    }

    public function getError(): mixed
    {
        if (array_key_exists('message', $this->data) && array_key_exists('code', $this->data)) {
            return $this->data;
        }

        return $this->data['error'] ?? null;
    }

    public function getErrorMessage(): mixed
    {
        if (is_null($this->getError())) {
            return null;
        }

        return $this->getError()['message'] ?? null;
    }

    public function getErrorCode(): mixed
    {
        if (is_null($this->getError())) {
            return null;
        }

        return $this->getError()['code'] ?? null;
    }

    public function isErrorIndexAlreadyExists(): bool
    {
        return $this->getErrorCode() == 'index_already_exists';
    }

    public function isErrorIndexNotFound(): bool
    {
        return $this->getErrorCode() == 'index_not_found';
    }

    public function isErrorMissingDocumentId(): bool
    {
        return $this->getErrorCode() == 'missing_document_id';
    }
}
