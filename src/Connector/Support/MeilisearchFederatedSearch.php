<?php

namespace Eelcol\LaravelMeilisearch\Connector\Support;

use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchQueryCollection;
use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use InvalidArgumentException;

/**
 * Search several indexes (or the same index with different queries) at once and
 * get one list of results, ranked by relevancy. Meilisearch 1.10+.
 *
 * See https://www.meilisearch.com/docs/learn/multi_search/performing_federated_search
 */
class MeilisearchFederatedSearch
{
    /**
     * Parameters that Meilisearch only accepts on the federation, not on the queries.
     */
    protected const FEDERATION_ONLY = ['limit', 'offset', 'page', 'hitsPerPage', 'facets'];

    /**
     * @var array<int, array{query: MeilisearchQuery, weight: ?float}>
     */
    protected array $queries = [];

    protected array $federation = [];

    /**
     * Add a query. A weight above 1.0 makes its results rank higher, below 1.0 lower.
     */
    public function addQuery(MeilisearchQuery $query, ?float $weight = null): self
    {
        if (!is_null($weight) && $weight < 0) {
            throw new InvalidArgumentException('The weight of a query cannot be negative');
        }

        $this->queries[] = ['query' => $query, 'weight' => $weight];

        return $this;
    }

    public function limit(int $limit, ?int $offset = null): self
    {
        $this->federation['limit'] = $limit;

        if (!is_null($offset)) {
            $this->federation['offset'] = $offset;
        }

        return $this;
    }

    /**
     * Use page based pagination, which returns the exact number of hits. Meilisearch 1.34+.
     */
    public function page(int $page, int $hitsPerPage = 20): self
    {
        $this->federation['page'] = $page;
        $this->federation['hitsPerPage'] = $hitsPerPage;

        return $this;
    }

    /**
     * Facets to return per index, for example ['products' => ['brand'], 'articles' => ['category']].
     * Meilisearch 1.11+.
     */
    public function facetsByIndex(array $facets): self
    {
        $this->federation['facetsByIndex'] = $facets;

        return $this;
    }

    /**
     * Merge the facets of all indexes into one facet distribution. Requires facetsByIndex().
     * Meilisearch 1.11+.
     */
    public function mergeFacets(?int $maxValuesPerFacet = null): self
    {
        $this->federation['mergeFacets'] = is_null($maxValuesPerFacet)
            ? (object) []
            : ['maxValuesPerFacet' => $maxValuesPerFacet];

        return $this;
    }

    /**
     * Return at most one document per value of this attribute, over all indexes.
     * The attribute must be filterable in every index. Meilisearch 1.40+.
     */
    public function distinct(string $attribute): self
    {
        $this->federation['distinct'] = $attribute;

        return $this;
    }

    /**
     * Set any other federation parameter.
     */
    public function withFederationParameters(array $parameters): self
    {
        $this->federation = array_merge($this->federation, $parameters);

        return $this;
    }

    /**
     * The request body for POST /multi-search
     */
    public function getRequestData(): array
    {
        $queries = [];
        foreach ($this->queries as $item) {
            $data = ['indexUid' => $item['query']->getIndex()] + $item['query']->getMeilisearchDataForMainQuery();
            $data = array_diff_key($data, array_flip(self::FEDERATION_ONLY));

            if (!is_null($item['weight'])) {
                $data['federationOptions'] = ['weight' => $item['weight']];
            }

            $queries[] = $data;
        }

        return [
            'federation' => empty($this->federation) ? (object) [] : $this->federation,
            'queries' => $queries,
        ];
    }

    /**
     * Every hit contains `_federation` with the index and query it came from,
     * see MeilisearchDocument::getFederation().
     */
    public function get(): MeilisearchQueryCollection
    {
        return Meilisearch::federatedSearch($this);
    }
}
