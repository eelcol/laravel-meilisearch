<?php

namespace Eelcol\LaravelMeilisearch\Connector\Support\Concerns;

use InvalidArgumentException;

/**
 * Search parameters, see https://www.meilisearch.com/docs/reference/api/search
 */
trait HasSearchParameters
{
    /**
     * Extra parameters for the search request.
     */
    protected array $searchParameters = [];

    /**
     * Parameters that influence which documents match. They are also used for the
     * extra queries that calculate disjunctive facets, so the counts stay correct.
     */
    protected static array $matchingParameters = [
        'attributesToSearchOn',
        'matchingStrategy',
        'locales',
        'hybrid',
        'vector',
        'rankingScoreThreshold',
        'distinct',
    ];

    protected ?array $similarTo = null;

    /**
     * Set any search parameter that has no dedicated method.
     */
    public function withParameters(array $parameters): self
    {
        $this->searchParameters = array_merge($this->searchParameters, $parameters);

        return $this;
    }

    public function getSearchParameters(): array
    {
        return $this->searchParameters;
    }

    /**
     * Only return these attributes of each document.
     */
    public function select(array $attributes): self
    {
        return $this->withParameters(['attributesToRetrieve' => $attributes]);
    }

    /**
     * Add `_rankingScore` (between 0 and 1) to every hit.
     */
    public function showRankingScore(bool $show = true): self
    {
        return $this->withParameters(['showRankingScore' => $show]);
    }

    /**
     * Add `_rankingScoreDetails` to every hit. Meilisearch 1.7+.
     */
    public function showRankingScoreDetails(bool $show = true): self
    {
        return $this->withParameters(['showRankingScoreDetails' => $show]);
    }

    /**
     * Leave out hits with a ranking score below the threshold (0.0 - 1.0). Meilisearch 1.9+.
     */
    public function rankingScoreThreshold(float $threshold): self
    {
        if ($threshold < 0 || $threshold > 1) {
            throw new InvalidArgumentException('The ranking score threshold must be between 0.0 and 1.0');
        }

        return $this->withParameters(['rankingScoreThreshold' => $threshold]);
    }

    /**
     * How query terms are matched: "last" (default), "all" or "frequency" (Meilisearch 1.9+).
     */
    public function matchingStrategy(string $strategy): self
    {
        if (!in_array($strategy, ['last', 'all', 'frequency'], true)) {
            throw new InvalidArgumentException("Unknown matching strategy '{$strategy}', use last, all or frequency");
        }

        return $this->withParameters(['matchingStrategy' => $strategy]);
    }

    /**
     * Return at most one document per value of this (filterable) attribute. Meilisearch 1.9+.
     */
    public function distinct(string $attribute): self
    {
        return $this->withParameters(['distinct' => $attribute]);
    }

    /**
     * The languages of the search query, as ISO-639-3 codes, for example ['nld', 'eng']. Meilisearch 1.10+.
     */
    public function locales(array $locales): self
    {
        return $this->withParameters(['locales' => $locales]);
    }

    /**
     * Highlight matching terms in these attributes. The result is in `_formatted`.
     */
    public function highlight(array $attributes = ['*'], ?string $preTag = null, ?string $postTag = null): self
    {
        return $this->withParameters(array_filter([
            'attributesToHighlight' => $attributes,
            'highlightPreTag' => $preTag,
            'highlightPostTag' => $postTag,
        ], fn ($value) => !is_null($value)));
    }

    /**
     * Crop these attributes around the matching terms. The result is in `_formatted`.
     */
    public function crop(array $attributes = ['*'], ?int $length = null, ?string $marker = null): self
    {
        return $this->withParameters(array_filter([
            'attributesToCrop' => $attributes,
            'cropLength' => $length,
            'cropMarker' => $marker,
        ], fn ($value) => !is_null($value)));
    }

    /**
     * Add `_matchesPosition` to every hit.
     */
    public function showMatchesPosition(bool $show = true): self
    {
        return $this->withParameters(['showMatchesPosition' => $show]);
    }

    /**
     * Return timing information about the search in `performanceDetails`. Meilisearch 1.35+.
     */
    public function showPerformanceDetails(bool $show = true): self
    {
        return $this->withParameters(['showPerformanceDetails' => $show]);
    }

    /**
     * Combine keyword search with semantic search using an embedder. Meilisearch 1.13+.
     * A semantic ratio of 0.0 is keyword search only, 1.0 is semantic search only.
     */
    public function hybrid(string $embedder, float $semanticRatio = 0.5): self
    {
        if ($semanticRatio < 0 || $semanticRatio > 1) {
            throw new InvalidArgumentException('The semantic ratio must be between 0.0 and 1.0');
        }

        return $this->withParameters(['hybrid' => ['embedder' => $embedder, 'semanticRatio' => $semanticRatio]]);
    }

    /**
     * Search with your own query vector. Needs hybrid() to name the embedder. Meilisearch 1.13+.
     *
     * @param array<float> $vector
     */
    public function vector(array $vector): self
    {
        return $this->withParameters(['vector' => $vector]);
    }

    /**
     * Return the embeddings of every hit in `_vectors`. Meilisearch 1.13+.
     */
    public function retrieveVectors(bool $retrieve = true): self
    {
        return $this->withParameters(['retrieveVectors' => $retrieve]);
    }

    /**
     * Find documents that are similar to the given document, instead of searching.
     * Filters, limit, offset, select(), retrieveVectors() and the ranking score options
     * are applied. Meilisearch 1.13+.
     */
    public function similarTo(string|int $documentId, string $embedder): self
    {
        $this->similarTo = ['id' => $documentId, 'embedder' => $embedder];

        return $this;
    }

    public function isSimilarQuery(): bool
    {
        return !is_null($this->similarTo);
    }

    /**
     * The request body for POST /indexes/{uid}/similar
     */
    public function getMeilisearchDataForSimilarQuery(): array
    {
        $data = $this->similarTo + [
            'filter' => $this->getSearchFilters(),
            'limit' => $this->getSearchLimit(),
            'offset' => $this->getSearchOffset(),
        ];

        $supported = ['attributesToRetrieve', 'showRankingScore', 'showRankingScoreDetails', 'rankingScoreThreshold', 'retrieveVectors'];

        return $data + array_intersect_key($this->searchParameters, array_flip($supported));
    }

    /**
     * The search parameters that also apply to the queries for disjunctive facets.
     */
    protected function getMatchingParameters(): array
    {
        $parameters = array_intersect_key($this->searchParameters, array_flip(static::$matchingParameters));

        if (!is_null($this->getAttributesToSearchOn())) {
            $parameters['attributesToSearchOn'] = $this->getAttributesToSearchOn();
        }

        return $parameters;
    }
}
