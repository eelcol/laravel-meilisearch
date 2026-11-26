<?php

namespace Eelcol\LaravelMeilisearch\Connector\Traits;

use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchTasksCollection;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchTask;
use InvalidArgumentException;

/**
 * Tasks, batches, webhooks, API keys, dumps, snapshots, export and stats.
 */
trait ManagesInstance
{
    /**
     * List tasks, newest first.
     *
     * @param array $filters for example ['statuses' => ['failed'], 'indexUids' => ['products'], 'limit' => 50]
     *                       or 'reverse' => true for oldest first (Meilisearch 1.12+),
     *                       see https://www.meilisearch.com/docs/reference/api/tasks#query-parameters
     */
    public function getTasks(array $filters = []): MeilisearchTasksCollection
    {
        return new MeilisearchTasksCollection(
            $this->request("tasks", $this->queryParameters($filters))
        );
    }

    /**
     * Cancel enqueued or processing tasks that match the filters.
     *
     * @param array $filters at least one filter is required, for example ['statuses' => ['enqueued']]
     */
    public function cancelTasks(array $filters): MeilisearchTask
    {
        $this->assertHasFilters($filters);

        return new MeilisearchTask(
            $this->postRequest($this->withQuery("tasks/cancel", $filters))
        );
    }

    /**
     * Delete finished tasks that match the filters from the task history.
     *
     * @param array $filters at least one filter is required, for example ['beforeEnqueuedAt' => '2024-01-01T00:00:00Z']
     */
    public function deleteTasks(array $filters): MeilisearchTask
    {
        $this->assertHasFilters($filters);

        return new MeilisearchTask(
            $this->deleteRequest($this->withQuery("tasks", $filters))
        );
    }

    /**
     * List batches: groups of tasks that were processed together. Meilisearch 1.12+.
     * Accepts the same filters as getTasks().
     */
    public function getBatches(array $filters = []): MeilisearchResponse
    {
        return $this->request("batches", $this->queryParameters($filters));
    }

    /**
     * Meilisearch 1.12+.
     */
    public function getBatch(int $batchUid): array
    {
        return $this->request("batches/" . $batchUid)->getData();
    }

    /**
     * @param array $options 'showInternalDatabaseSizes' => true or 'sizeFormat' => 'human' (Meilisearch 1.44+)
     */
    public function getStats(?string $index = null, array $options = []): MeilisearchResponse
    {
        $path = $index ? "indexes/" . $index . "/stats" : "stats";

        return $this->request($path, $this->queryParameters($options));
    }

    /**
     * Create a dump of the whole instance, to migrate to another Meilisearch version.
     */
    public function createDump(): MeilisearchTask
    {
        return new MeilisearchTask($this->postRequest("dumps"));
    }

    /**
     * Create a snapshot of the whole instance. Meilisearch 1.5+.
     */
    public function createSnapshot(): MeilisearchTask
    {
        return new MeilisearchTask($this->postRequest("snapshots"));
    }

    /**
     * Copy indexes (documents and settings) to another Meilisearch instance. Meilisearch 1.16+.
     *
     * @param array $options for example ['apiKey' => '...', 'indexes' => ['products*' => ['filter' => "brand = 'Nike'"]]]
     */
    public function export(string $url, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest("export", ['url' => $url] + $options)
        );
    }

    /**
     * Webhooks are called when tasks finish. Meilisearch 1.17+.
     */
    public function getWebhooks(): array
    {
        return $this->request("webhooks")->getData();
    }

    public function getWebhook(string $uuid): array
    {
        return $this->request("webhooks/" . $uuid)->getData();
    }

    /**
     * @param array<string, string> $headers sent with every call, for example ['Authorization' => 'Bearer ...']
     */
    public function createWebhook(string $url, array $headers = []): array
    {
        $data = ['url' => $url];
        if (!empty($headers)) {
            $data['headers'] = $headers;
        }

        return $this->postRequest("webhooks", $data)->getData();
    }

    /**
     * @param array $data 'url' and/or 'headers'. Set a header to null to remove it.
     */
    public function updateWebhook(string $uuid, array $data): array
    {
        return $this->patchRequest("webhooks/" . $uuid, $data)->getData();
    }

    public function deleteWebhook(string $uuid): void
    {
        $this->deleteRequest("webhooks/" . $uuid);
    }

    /**
     * API keys. Requires the master key.
     */
    public function getKeys(array $query = []): MeilisearchResponse
    {
        return $this->request("keys", $this->queryParameters($query));
    }

    public function getKey(string $keyOrUid): array
    {
        return $this->request("keys/" . $keyOrUid)->getData();
    }

    /**
     * @param array $actions for example ['search'] or ['documents.add', 'documents.delete']
     * @param array $indexes index names or patterns, for example ['products', 'logs_*']
     * @param string|null $expiresAt ISO 8601 date, or null for a key that does not expire
     */
    public function createKey(array $actions, array $indexes, ?string $expiresAt = null, array $options = []): array
    {
        return $this->postRequest("keys", [
            'actions' => $actions,
            'indexes' => $indexes,
            'expiresAt' => $expiresAt,
        ] + $options)->getData();
    }

    /**
     * Only the name and description of a key can be changed.
     */
    public function updateKey(string $keyOrUid, array $data): array
    {
        return $this->patchRequest("keys/" . $keyOrUid, $data)->getData();
    }

    public function deleteKey(string $keyOrUid): void
    {
        $this->deleteRequest("keys/" . $keyOrUid);
    }

    protected function assertHasFilters(array $filters): void
    {
        if (empty($this->queryParameters($filters))) {
            throw new InvalidArgumentException('At least one filter is required, use for example statuses, types, indexUids or uids');
        }
    }
}
