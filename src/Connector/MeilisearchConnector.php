<?php

namespace Eelcol\LaravelMeilisearch\Connector;

use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchDocumentsCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchFacetValuesCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchIndexCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchQueryCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchTasksCollection;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchDocument;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchHealth;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchIndexItem;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchTask;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchFederatedSearch;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchMultiSearch;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\Support\SettingsComparator;
use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use Eelcol\LaravelMeilisearch\Connector\Traits\ManagesInstance;
use Eelcol\LaravelMeilisearch\Connector\Traits\ManagesSettings;
use Eelcol\LaravelMeilisearch\Exceptions\CannotFilterOnAttribute;
use Eelcol\LaravelMeilisearch\Exceptions\CannotSearchOnAttribute;
use Eelcol\LaravelMeilisearch\Exceptions\CannotSortByAttribute;
use Eelcol\LaravelMeilisearch\Exceptions\DocumentNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\IncorrectMeilisearchKey;
use Eelcol\LaravelMeilisearch\Exceptions\IndexAlreadyExists;
use Eelcol\LaravelMeilisearch\Exceptions\IndexNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\InvalidParameterSupplied;
use Eelcol\LaravelMeilisearch\Exceptions\InvalidQuery;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchConnectionFailed;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchTimeout;
use Eelcol\LaravelMeilisearch\Exceptions\MissingDocumentId;
use Eelcol\LaravelMeilisearch\Exceptions\NoMeilisearchHostGiven;
use Eelcol\LaravelMeilisearch\Exceptions\NotEnoughDocumentsToOrderRandomly;
use Eelcol\LaravelMeilisearch\Exceptions\TaskFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class MeilisearchConnector
{
    use ManagesSettings;
    use ManagesInstance;

    protected PendingRequest $http;

    protected ?string $textFilterStrategy = null;

    public function __construct(
        protected array $connection_data
    ) {
        //
    }

    /**
     * @throws NoMeilisearchHostGiven
     */
    protected function connection(): PendingRequest
    {
        if (isset($this->http)) {
            return $this->http;
        }

        if (!isset($this->connection_data['host'])) {
            throw new NoMeilisearchHostGiven();
        }

        $this->http = Http::baseUrl($this->connection_data['host'])
            ->timeout($this->getTimeout())
            ->connectTimeout($this->getConnectTimeout());

        if (isset($this->connection_data['key']) && !empty($this->connection_data['key'])) {
            $this->http->withToken($this->connection_data['key']);
        }

        return $this->http;
    }

    /**
     * The maximum number of seconds to wait for an answer, 'timeout' in config/meilisearch.php.
     */
    public function getTimeout(): float
    {
        return (float) ($this->connection_data['timeout'] ?? 30);
    }

    /**
     * The maximum number of seconds to wait for a connection, 'connect_timeout' in config/meilisearch.php.
     */
    public function getConnectTimeout(): float
    {
        return (float) ($this->connection_data['connect_timeout'] ?? 10);
    }

    /**
     * Send a request. Time-outs and connection problems are converted to exceptions of this package.
     *
     * @throws MeilisearchTimeout when there is no answer in time, or the answer is HTTP 408, 504 or 524
     * @throws MeilisearchConnectionFailed when Meilisearch cannot be reached
     */
    protected function send(string $method, string $path, mixed $data = []): Response
    {
        try {
            $response = $this->connection()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            if (self::isTimeout($e)) {
                $connecting = self::isConnectTimeout($e);
                $seconds = $connecting ? $this->getConnectTimeout() : $this->getTimeout();

                throw new MeilisearchTimeout(
                    sprintf(
                        $connecting
                            ? 'Could not connect to Meilisearch within %s seconds (%s %s)'
                            : 'Meilisearch did not answer within %s seconds (%s %s)',
                        $seconds,
                        strtoupper($method),
                        $path
                    ),
                    0,
                    strtoupper($method),
                    $path,
                    $seconds,
                    $e
                );
            }

            throw new MeilisearchConnectionFailed(
                sprintf('Could not connect to Meilisearch (%s %s): %s', strtoupper($method), $path, $e->getMessage()),
                0,
                $e
            );
        }

        if (in_array($response->status(), [408, 504, 524], true)) {
            throw new MeilisearchTimeout(
                sprintf(
                    'Meilisearch answered with HTTP %d (%s) for %s %s',
                    $response->status(),
                    $response->status() === 408 ? 'Request Timeout' : 'Gateway Timeout',
                    strtoupper($method),
                    $path
                ),
                $response->status(),
                strtoupper($method),
                $path,
                $this->getTimeout()
            );
        }

        return $response;
    }

    protected static function isConnectTimeout(ConnectionException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'connection timed out') || str_contains($message, 'resolving timed out');
    }

    protected static function isTimeout(ConnectionException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'curl error 28')
            || str_contains($message, 'timed out')
            || str_contains($message, 'timeout');
    }

    /**
     * @param string $path
     * @param array<string, mixed> $query
     * @return MeilisearchResponse
     * @throws IncorrectMeilisearchKey
     */
    protected function request(string $path, array $query = []): MeilisearchResponse
    {
        $response = $this->send('get', $path, $query);

        if ($response->status() == 403) {
            throw new IncorrectMeilisearchKey("Incorrect Meilisearch key is given. Enter a blank string to not use a key.");
        }

        return new MeilisearchResponse($response);
    }

    /**
     * GET a route and return the decoded JSON as is. Unlike request(), the value
     * may also be a string, number, boolean or null (for example single settings).
     *
     * @throws IncorrectMeilisearchKey
     * @throws MeilisearchApiException
     */
    protected function requestValue(string $path, array $query = []): mixed
    {
        $response = $this->send('get', $path, $query);

        if ($response->status() == 403) {
            throw new IncorrectMeilisearchKey("Incorrect Meilisearch key is given. Enter a blank string to not use a key.");
        }

        if ($response->failed()) {
            // throws the matching exception when the body contains a Meilisearch error
            new MeilisearchResponse($response);

            throw new MeilisearchApiException(
                "Meilisearch returned HTTP " . $response->status() . " for " . $path,
                httpStatus: $response->status()
            );
        }

        return $response->json();
    }

    /**
     * @throws MissingDocumentId
     * @throws IndexNotFound
     * @throws IndexAlreadyExists
     */
    protected function postRequest(string $path, array|object $options = []): MeilisearchResponse
    {
        $response = $this->send('post', $path, $options);

        return new MeilisearchResponse($response);
    }

    /**
     * @throws MissingDocumentId
     * @throws IndexAlreadyExists
     * @throws IndexNotFound
     */
    protected function putRequest(string $path, array $options = []): MeilisearchResponse
    {
        $response = $this->send('put', $path, $options);

        return new MeilisearchResponse($response);
    }

    /**
     * @throws MissingDocumentId
     * @throws IndexNotFound
     * @throws IndexAlreadyExists
     */
    protected function patchRequest(string $path, array $options = []): MeilisearchResponse
    {
        $response = $this->send('patch', $path, $options);

        return new MeilisearchResponse($response);
    }

    /**
     * @throws MissingDocumentId
     * @throws IndexAlreadyExists
     * @throws IndexNotFound
     */
    protected function deleteRequest(string $path): MeilisearchResponse
    {
        $response = $this->send('delete', $path);

        return new MeilisearchResponse($response);
    }

    /**
     * Get all indexes. Meilisearch paginates this endpoint (20 per page by default),
     * so all pages are fetched.
     */
    public function getAllIndexes(): MeilisearchIndexCollection
    {
        $limit = 100;
        $offset = 0;
        $indexes = [];

        do {
            $response = $this->request("indexes", ['limit' => $limit, 'offset' => $offset]);

            foreach ($response as $item) {
                $indexes[] = $item;
            }

            $total = $response->getTotalHits();
            $offset += $limit;

            // without pagination metadata (Meilisearch < 0.28) everything is returned at once
        } while (!is_null($total) && count($response) > 0 && $offset < $total);

        return new MeilisearchIndexCollection($indexes);
    }

    public function indexExists(string $index): bool
    {
        try {
            $this->getIndexInformation($index);
        } catch (IndexNotFound) {
            return false;
        }

        return true;
    }

    /**
     * @throws IndexNotFound
     */
    public function getIndexInformation(string $index): MeilisearchIndexItem
    {
        return new MeilisearchIndexItem(
            $this->request("indexes/" . $index)->getData()
        );
    }

    public function createIndex(string $index, string $primaryKey = 'id'): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest("indexes", [
                'uid' => $index,
                'primaryKey' => $primaryKey
            ])
        );
    }

    public function deleteIndex(string $index): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->deleteRequest("indexes/" . $index)
        );
    }

    /**
     * Swap two indexes. With $rename (Meilisearch 1.18+), index A is renamed to B instead,
     * which requires that index B does not exist.
     */
    public function swapIndex(string $indexA, string $indexB, bool $rename = false): MeilisearchTask
    {
        return $this->swapIndexes([[$indexA, $indexB]], $rename);
    }

    /**
     * Swap several pairs of indexes in one atomic task, for example [['a', 'a_new'], ['b', 'b_new']].
     */
    public function swapIndexes(array $pairs, bool $rename = false): MeilisearchTask
    {
        $swaps = array_map(function (array $pair) use ($rename) {
            $swap = ['indexes' => array_values($pair)];

            if ($rename) {
                $swap['rename'] = true;
            }

            return $swap;
        }, $pairs);

        return new MeilisearchTask($this->postRequest("swap-indexes", $swaps));
    }

    /**
     * Rename an index. Meilisearch 1.18+.
     */
    public function renameIndex(string $index, string $newName): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->patchRequest("indexes/" . $index, ['uid' => $newName])
        );
    }

    /**
     * Change the primary key. Only possible while the index has no documents.
     */
    public function updatePrimaryKey(string $index, string $primaryKey): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->patchRequest("indexes/" . $index, ['primaryKey' => $primaryKey])
        );
    }

    /**
     * Reorganize the storage of an index, which can make search faster. Meilisearch 1.23+.
     */
    public function compactIndex(string $index): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest("indexes/" . $index . "/compact")
        );
    }

    /**
     * List the fields of an index with their settings (searchable, filterable, ...). Meilisearch 1.33+.
     *
     * @param array $query for example ['filter' => ['filterable' => true], 'limit' => 100]
     */
    public function getIndexFields(string $index, array $query = []): array
    {
        return $this->postRequest("indexes/" . $index . "/fields", (object) $query)->getData();
    }

    /**
     * @param string $index
     * @param string $new_index_name
     * @return bool
     * @throws \Eelcol\LaravelMeilisearch\Exceptions\IndexAlreadyExists
     * @throws \Eelcol\LaravelMeilisearch\Exceptions\IndexNotFound
     * @throws \Eelcol\LaravelMeilisearch\Exceptions\MissingDocumentId
     *
     * Create a new index with the same primary key and settings as an existing index.
     * Documents are not copied. Embedders are not copied, because Meilisearch masks their API keys.
     */
    public function copyIndex(string $index, string $new_index_name): bool
    {
        $index_info = $this->getIndexInformation($index);
        $task = $this->createIndex($new_index_name, $index_info->getPrimaryKey());

        // now wait till the task is finished
        try {
            $task->wait();
        } catch (TaskFailed) {
            trigger_error("Failed creating index!");
            return false;
        }

        // copy all settings (ranking rules, synonyms, stop words, typo tolerance, pagination, faceting, ...)
        $settings = $this->getSettings($index)->getData();

        // embedders are skipped: Meilisearch masks their API keys, so they cannot be copied reliably
        unset($settings['embedders']);

        // empty settings equal the defaults of a new index. They are skipped because empty JSON
        // objects (like "synonyms": {}) are decoded to [] and would be rejected when sent back.
        $settings = array_filter($settings, fn ($value) => $value !== []);

        try {
            $this->updateSettings($new_index_name, $settings)->wait();
        } catch (TaskFailed) {
            trigger_error("Failed copying index settings!");
            return false;
        }

        return true;
    }

    /**
     * Add or replace a document.
     *
     * @param array|object $data
     * @param array $options 'primaryKey', 'customMetadata' (1.26+) or 'skipCreation' (1.31+)
     */
    public function addDocument(string $index, mixed $data, array $options = []): MeilisearchTask
    {
        return $this->addDocuments($index, [$this->transformData($data)], $options);
    }

    /**
     * Add or replace documents. Existing documents with the same id are replaced completely.
     *
     * @param array|Collection $data
     * @param array $options 'primaryKey', 'customMetadata' (1.26+) or 'skipCreation' (1.31+):
     *                       with skipCreation, documents that do not exist yet are ignored
     */
    public function addDocuments(string $index, mixed $data, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest($this->withQuery("indexes/" . $index . "/documents", $options), $this->transformDocuments($data))
        );
    }

    /**
     * Add documents or update their attributes. Attributes that are not given keep their value.
     *
     * @param array|Collection $data
     * @param array $options 'primaryKey', 'customMetadata' (1.26+) or 'skipCreation' (1.31+)
     */
    public function updateDocuments(string $index, mixed $data, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->putRequest($this->withQuery("indexes/" . $index . "/documents", $options), $this->transformDocuments($data))
        );
    }

    public function updateDocument(string $index, mixed $data, array $options = []): MeilisearchTask
    {
        return $this->updateDocuments($index, [$this->transformData($data)], $options);
    }

    protected function transformDocuments(mixed $data): array
    {
        if (is_a($data, Collection::class)) {
            return $data->filter()->map(fn ($item) => $this->transformData($item))->values()->toArray();
        }

        return array_values(array_map(fn ($item) => is_array($item) ? $item : $this->transformData($item), $data));
    }

    /**
     * @param string $index
     * @param array<string, mixed> $query
     * @return MeilisearchDocumentsCollection
     * @throws InvalidParameterSupplied
     * @throws IndexNotFound
     */
    public function getDocuments(string $index, array $query = []): MeilisearchDocumentsCollection
    {
        try {
            $response = $this->postRequest("indexes/" . $index . "/documents/fetch", (object) $query);
        } catch (MeilisearchApiException $e) {
            if (get_class($e) !== MeilisearchApiException::class) {
                throw $e;
            }

            throw new InvalidParameterSupplied(
                $e->getMessage(), $e->getErrorCode(), $e->getErrorType(), $e->getErrorLink(), $e->getHttpStatus(), $e
            );
        }

        return new MeilisearchDocumentsCollection(
            $index,
            $response
        );
    }

    /**
     * @param array $query for example ['fields' => ['id', 'title'], 'retrieveVectors' => true]
     * @throws DocumentNotFound
     */
    public function getDocument(string $index, string|int $id, array $query = []): MeilisearchDocument
    {
        $response = $this->request("indexes/" . $index . "/documents/" . rawurlencode((string) $id), $this->queryParameters($query));

        return MeilisearchDocument::fromArray(TextFilters::strip($response->getData()));
    }

    /**
     * @param array<int|string> $ids
     * @param array $options 'customMetadata' (1.26+)
     */
    public function deleteDocuments(string $index, array $ids, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest($this->withQuery("indexes/" . $index . "/documents/delete-batch", $options), array_values($ids))
        );
    }

    /**
     * @param array $options 'customMetadata' (1.26+)
     */
    public function deleteDocument(string $index, string|int $id, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->deleteRequest($this->withQuery("indexes/" . $index . "/documents/" . rawurlencode((string) $id), $options))
        );
    }

    /**
     * Delete all documents of an index. The index and its settings are kept.
     *
     * @param array $options 'customMetadata' (1.26+)
     */
    public function deleteAllDocuments(string $index, array $options = []): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->deleteRequest($this->withQuery("indexes/" . $index . "/documents", $options))
        );
    }

    public function query(string $index): MeilisearchQuery
    {
        return new MeilisearchQuery($index);
    }

    /**
     * @throws MissingDocumentId
     * @throws IndexNotFound
     * @throws IndexAlreadyExists
     */
    public function deleteFromQuery(MeilisearchQuery $query): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->postRequest(
                "indexes/" . $query->getIndex() . "/documents/delete",
                ['filter' => $query->getSearchFilters()]
            )
        );
    }

    /**
     * Search the values of a facet.
     *
     * @param array $options other facet search parameters, for example 'q', 'filter',
     *                       'matchingStrategy', 'attributesToSearchOn' or 'exhaustiveFacetCount' (Meilisearch 1.14+)
     */
    public function searchFacetValues(string $index, string $facetName, string $facetQuery = '', array $options = []): MeilisearchFacetValuesCollection
    {
        return new MeilisearchFacetValuesCollection(
            $this->postRequest(
                "indexes/" . $index . "/facet-search",
                ['facetName' => $facetName, 'facetQuery' => $facetQuery] + $options
            )
        );
    }

    /**
     * @param MeilisearchQuery $query
     * @return MeilisearchQueryCollection
     * @throws NotEnoughDocumentsToOrderRandomly
     * @throws CannotFilterOnAttribute
     * @throws CannotSortByAttribute
     * @throws CannotSearchOnAttribute
     * @throws InvalidQuery
     */
    public function searchDocuments(MeilisearchQuery $query): MeilisearchQueryCollection
    {
        if ($query->shouldOrderRandomly()) {
            return $this->searchDocumentsInRandomOrder($query);
        }

        if ($query->isSimilarQuery()) {
            $response = $this->send('post', 
                "indexes/" . $query->getIndex() . "/similar",
                $query->getMeilisearchDataForSimilarQuery()
            );
        } elseif ($query->shouldQueryForMetadata()) {
            // perform separate queries with the filters to get the meta data
            // for example: you want to query all products with color = black
            // but you still want to receive the number of products for the other colors
            // so you still want to know how many products have the color 'red' or 'yellow' etc
            // in that case, we need to make one extra query for this meta-data
            // and skip some filters
            // another example: you want to query all products with color = black and size = M. Another filter is category
            // now you want to know:
            // - the number of products for every category, for black and size M products
            // - the number of products for every color, for products that have size M
            // - the number of products for every size, for products that have a black color
            // this leads to 1 additional query for every filter used.
            // but it is all combined in a single request
            $response = $this->send('post', "multi-search", [
                'queries' => array_merge(
                    [['indexUid' => $query->getIndex()] + $query->getMeilisearchDataForMainQuery()],
                    $query->getMeilisearchDataForMetadataQueries()
                )
            ]);
        } else {
            $response = $this->send('post', "indexes/" . $query->getIndex() . "/search", $query->getMeilisearchDataForMainQuery());
        }

        $this->throwForSearchError($response);

        return (new MeilisearchQueryCollection($response));
    }

    /**
     * @throws CannotFilterOnAttribute
     * @throws CannotSortByAttribute
     * @throws CannotSearchOnAttribute
     * @throws InvalidQuery
     * @throws MeilisearchApiException
     */
    protected function throwForSearchError(Response $response): void
    {
        if ($response->clientError()) {
            $message = (string) ($response->json('message') ?? 'Meilisearch returned HTTP ' . $response->status());

            if (preg_match("/Attribute `(.*)` is not filterable/i", $message, $matches)) {
                throw new CannotFilterOnAttribute($matches[1]);
            }

            if (preg_match("/Attribute `(.*)` is not sortable/i", $message, $matches)) {
                throw new CannotSortByAttribute($matches[1]);
            }

            if (preg_match("/Attribute `(.*)` is not searchable/i", $message, $matches)) {
                throw new CannotSearchOnAttribute($matches[1]);
            }

            throw new InvalidQuery(
                $message,
                $response->json('code'),
                $response->json('type'),
                $response->json('link'),
                $response->status()
            );
        }

        if ($response->failed()) {
            // server errors: throws the exception that belongs to the Meilisearch error
            new MeilisearchResponse($response);
        }
    }

    /**
     * Start a federated search: several queries, one ranked list of results. Meilisearch 1.10+.
     */
    public function federation(): MeilisearchFederatedSearch
    {
        return new MeilisearchFederatedSearch();
    }

    /**
     * @throws MeilisearchApiException
     */
    public function federatedSearch(MeilisearchFederatedSearch $search): MeilisearchQueryCollection
    {
        $response = $this->send('post', "multi-search", $search->getRequestData());

        if ($response->failed()) {
            // throws the exception that belongs to the Meilisearch error
            new MeilisearchResponse($response);
        }

        return new MeilisearchQueryCollection($response);
    }

    public function multipleSearchDocuments(MeilisearchMultiSearch $search): MeilisearchQueryCollection
    {
        $response = $this->send('post', "multi-search", [
            'queries' => $search->getQueryParam()
        ]);

        $this->throwForSearchError($response);

        return (new MeilisearchQueryCollection($response));
    }

    /**
     * @throws NotEnoughDocumentsToOrderRandomly
     * @throws CannotFilterOnAttribute
     * @throws CannotSortByAttribute
     */
    protected function searchDocumentsInRandomOrder(MeilisearchQuery $query): MeilisearchQueryCollection
    {
        // first load the total number of documents in this index
        // applying the requested filters
        $response = $this->send('post', "indexes/".$query->getIndex()."/search", [
            'q' => $query->getSearchQuery()
        ] + [
            'filter' => $query->getSearchFilters(),
            'page' => 1,
            'hitsPerPage' => 1,
        ]);

        $this->throwForSearchError($response);

        $response = new MeilisearchResponse($response);
        $num_documents = $response->getTotalHits();

        if ($num_documents < $query->getSearchLimit()) {
            throw new NotEnoughDocumentsToOrderRandomly("Only " . $num_documents . " found.");
        }

        // now get random items
        $numbers = range(0, ($num_documents-1));
        shuffle($numbers);

        $search = new MeilisearchMultiSearch();

        for ($i = 0; $i < $query->getSearchLimit(); $i++) {
            $offset = $numbers[$i];

            // one document per page: the document at position $offset is on page $offset + 1
            $newQuery = clone $query;
            $newQuery->page($offset + 1)->hitsPerPage(1)->limit(1);

            $search->addQuery($newQuery);
        }

        // perform queries
        return $search->perform();
    }

    public function updateFilterableAttributes(string $index, array $attributes): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->putRequest("indexes/".$index."/settings/filterable-attributes", $attributes)
        );
    }

    public function getFilterableAttributes(string $index): MeilisearchResponse
    {
        return $this->request("indexes/".$index."/settings/filterable-attributes");
    }

    public function syncFilterableAttributes(string $index, array $attributes): ?MeilisearchTask
    {
        $current_attributes = $this->getFilterableAttributes($index)->getData();

        if (! SettingsComparator::sameItemsIgnoringOrder($attributes, $current_attributes)) {
            return $this->updateFilterableAttributes($index, $attributes);
        }

        return null;
    }

    public function updateSearchableAttributes(string $index, array $attributes): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->putRequest("indexes/".$index."/settings/searchable-attributes", $attributes)
        );
    }

    public function getSearchableAttributes(string $index): MeilisearchResponse
    {
        return $this->request("indexes/".$index."/settings/searchable-attributes");
    }

    public function syncSearchableAttributes(string $index, array $attributes): ?MeilisearchTask
    {
        $current_attributes = $this->getSearchableAttributes($index)->getData();

        // order is meaningful for searchable attributes: earlier attributes rank higher
        if (array_values($attributes) !== array_values((array) $current_attributes)) {
            return $this->updateSearchableAttributes($index, $attributes);
        }

        return null;
    }

    public function getSortableAttributes(string $index): MeilisearchResponse
    {
        return $this->request("indexes/".$index."/settings/sortable-attributes");
    }

    public function updateSortableAttributes(string $index, array $attributes): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->putRequest("indexes/".$index."/settings/sortable-attributes", $attributes)
        );
    }

    public function syncSortableAttributes(string $index, array $attributes): ?MeilisearchTask
    {
        $current_attributes = $this->getSortableAttributes($index)->getData();

        if (! SettingsComparator::sameItemsIgnoringOrder($attributes, $current_attributes)) {
            return $this->updateSortableAttributes($index, $attributes);
        }

        return null;
    }

    public function getRankingRules(string $index): MeilisearchResponse
    {
        return $this->request("indexes/" . $index . "/settings/ranking-rules");
    }

    public function updateRankingRules(string $index, array $rules): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->putRequest("indexes/" . $index . "/settings/ranking-rules", $rules)
        );
    }

    public function syncRankingRules(string $index, array $rules): ?MeilisearchTask
    {
        $current_rules = $this->getRankingRules($index)->getData();

        // order is meaningful for ranking rules: they are applied in sequence
        if (array_values($rules) !== array_values((array) $current_rules)) {
            return $this->updateRankingRules($index, $rules);
        }

        return null;
    }

    public function setMaxTotalHits(string $index, int $max_total_hits): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->patchRequest("indexes/".$index."/settings/pagination", [
                'maxTotalHits' => $max_total_hits
            ])
        );
    }

    public function getPaginationSettings($index): MeilisearchResponse
    {
        return $this->request("indexes/".$index."/settings/pagination");
    }

    public function setMaxValuesPerFacet(string $index, int $max_values_per_facet): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->patchRequest("indexes/".$index."/settings/faceting", [
                'maxValuesPerFacet' => $max_values_per_facet
            ])
        );
    }

    public function getFacetingSettings($index): MeilisearchResponse
    {
        return $this->request("indexes/".$index."/settings/faceting");
    }

    public function getHealth(): MeilisearchHealth
    {
        return new MeilisearchHealth(
            $this->request("health")
        );
    }

    public function getTask(int $taskId): MeilisearchTask
    {
        return new MeilisearchTask($this->request("tasks/" . $taskId));
    }

    public function getVersion(): string
    {
        return $this->request("version")['pkgVersion'];
    }

    /**
     * Convert values for use in a query string: lists become comma separated, booleans true/false.
     */
    protected function queryParameters(array $query): array
    {
        $parameters = [];
        foreach ($query as $key => $value) {
            if (is_null($value)) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(',', $value);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            $parameters[$key] = $value;
        }

        return $parameters;
    }

    protected function withQuery(string $path, array $query): string
    {
        $parameters = $this->queryParameters($query);

        return empty($parameters) ? $path : $path . '?' . http_build_query($parameters);
    }

    protected function transformData(mixed $data): array
    {
        $textFilters = is_object($data) && method_exists($data, 'getMeilisearchTextFilters')
            ? $data->getMeilisearchTextFilters()
            : [];

        if (is_object($data) && method_exists($data, 'toMeilisearch')) {
            $data = $data->toMeilisearch();
        } elseif (is_object($data) && method_exists($data, 'toSearchableArray')) {
            $data = $data->toSearchableArray();
        } elseif (is_object($data)) {
            $data = $data->toArray();
        }

        $data += ['updated_at' => now()->format('Y-m-d H:i:s')];

        if (!empty($textFilters)) {
            $data = $this->addTextFilterFields($data, $textFilters);
        }

        return $data;
    }

    /**
     * Add the fields for text filters (whereHasWords, whereContains, ...) to one document
     * or a list of documents. Models with the HasMeilisearchTextFilters trait get them automatically.
     *
     *     Meilisearch::withTextFilters($documents, ['title' => ['words', 'contains']]);
     *
     * @param array $documents one document, or a list of documents
     * @param array $attributes for example ['title'] for both types, or ['title' => 'contains']
     */
    public function withTextFilters(array $documents, array $attributes): array
    {
        if (!array_is_list($documents)) {
            return $this->addTextFilterFields($documents, $attributes);
        }

        return array_map(fn (array $document) => $this->addTextFilterFields($document, $attributes), $documents);
    }

    /**
     * The filterableAttributes entries for the generated text filter fields. On Meilisearch 1.14+
     * facet search and comparisons are turned off for these fields, which keeps the index smaller.
     */
    public function getTextFilterFilterableAttributes(array $attributes): array
    {
        $fields = TextFilters::fieldNames($attributes);

        if (version_compare(ltrim($this->getVersion(), 'v'), '1.14', '<')) {
            return $fields;
        }

        return [[
            'attributePatterns' => $fields,
            'features' => ['facetSearch' => false, 'filter' => ['equality' => true, 'comparison' => false]],
        ]];
    }

    protected function addTextFilterFields(array $document, array $attributes): array
    {
        return TextFilters::addFields(
            $document,
            $attributes,
            ['strategy' => $this->getTextFilterStrategy()] + $this->getTextFilterOptions()
        );
    }

    /**
     * The options from the 'text_filters' key in config/meilisearch.php, with defaults.
     */
    public function getTextFilterOptions(): array
    {
        return ($this->connection_data['text_filters'] ?? []) + TextFilters::DEFAULTS;
    }

    /**
     * How parts of words are stored and filtered: 'suffixes' with STARTS WITH (Meilisearch 1.17+)
     * or 'substrings' with = (older versions). With 'auto', the version of the server decides.
     */
    public function getTextFilterStrategy(): string
    {
        if (!is_null($this->textFilterStrategy)) {
            return $this->textFilterStrategy;
        }

        $strategy = $this->getTextFilterOptions()['strategy'];

        if ($strategy === 'auto') {
            $version = ltrim($this->getVersion(), 'v');
            $strategy = version_compare($version, '1.17', '>=')
                ? TextFilters::STRATEGY_SUFFIXES
                : TextFilters::STRATEGY_SUBSTRINGS;
        }

        if (!in_array($strategy, [TextFilters::STRATEGY_SUFFIXES, TextFilters::STRATEGY_SUBSTRINGS], true)) {
            throw new \InvalidArgumentException("Unknown text filter strategy '{$strategy}', use auto, suffixes or substrings");
        }

        return $this->textFilterStrategy = $strategy;
    }
}