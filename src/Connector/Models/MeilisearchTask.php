<?php

namespace Eelcol\LaravelMeilisearch\Connector\Models;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchModel;
use Eelcol\LaravelMeilisearch\Connector\Traits\HandlesErrors;
use Eelcol\LaravelMeilisearch\Exceptions\IndexAlreadyExists;
use Eelcol\LaravelMeilisearch\Exceptions\IndexNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\MissingDocumentId;
use Eelcol\LaravelMeilisearch\Exceptions\TaskFailed;
use Eelcol\LaravelMeilisearch\Exceptions\TaskTimedOut;

class MeilisearchTask extends MeilisearchModel
{
    use HandlesErrors;

    public function __construct(?MeilisearchResponse $response = null)
    {
        if (!is_null($response)) {
            /** @var array{taskUid?: int, uid?: int, indexUid: string, status: string, type: string, details?: array, error?: array, duration?: string|null, enqueuedAt: string, startedAt: string, finishedAt: string} $this- >data */
            $this->data = $response->getData();
        }
    }

    public static function fromArray(array $data): self
    {
        return (new self())->setData($data);
    }

    /**
     * @throws IndexAlreadyExists
     * @throws IndexNotFound
     * @throws MissingDocumentId
     */
    public function checkStatus(): self
    {
        $status = Meilisearch::getTask($this->getUid());

        $this->data = $status->getData();

        if ($this->isFailed()) {
            $this->checkForErrors();
        }

        return $this;
    }

    /**
     * Wait until the task has succeeded.
     *
     * @param float|null $timeout maximum number of seconds to wait, null waits indefinitely
     * @param int $interval milliseconds between status checks
     *
     * @throws MissingDocumentId
     * @throws IndexNotFound
     * @throws IndexAlreadyExists
     * @throws TaskFailed
     * @throws TaskTimedOut
     */
    public function wait(?float $timeout = null, int $interval = 1000): void
    {
        $deadline = is_null($timeout) ? null : microtime(true) + $timeout;

        $this->checkStatus();
        while ($this->isNotSucceeded()) {
            if ($this->isFailed()) {
                throw new TaskFailed($this->getErrorMessage() ?? "Task {$this->getUid()} failed");
            }

            $sleep = max($interval, 1) / 1000;

            if (!is_null($deadline)) {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0) {
                    throw new TaskTimedOut(
                        "Task {$this->getUid()} did not finish within {$timeout} seconds (status: {$this->getStatus()})"
                    );
                }

                $sleep = min($sleep, $remaining);
            }

            usleep((int) round($sleep * 1_000_000));
            $this->checkStatus();
        }
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function setData(array $data): self
    {
        $this->data = $data;

        return $this;
    }

    public function isEnqueued(): bool
    {
        return $this->data['status'] == 'enqueued';
    }

    public function isProcessing(): bool
    {
        return $this->data['status'] == 'processing';
    }

    public function isSucceeded(): bool
    {
        return $this->data['status'] == 'succeeded';
    }

    public function isFailed(): bool
    {
        return $this->data['status'] == 'failed';
    }

    public function isNotSucceeded(): bool
    {
        return $this->data['status'] != 'succeeded';
    }

    public function getUid(): int
    {
        return $this->data['taskUid'] ?? $this->data['uid'];
    }

    public function getIndexUid(): string
    {
        return $this->data['indexUid'];
    }

    public function getStatus(): string
    {
        return $this->data['status'];
    }

    public function getType(): string
    {
        return $this->data['type'];
    }

    public function getDetails(): mixed
    {
        return $this->data['details'] ?? null;
    }
}
