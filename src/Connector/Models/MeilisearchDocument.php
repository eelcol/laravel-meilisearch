<?php

namespace Eelcol\LaravelMeilisearch\Connector\Models;

use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchModel;

class MeilisearchDocument extends MeilisearchModel
{
    public function __construct(?MeilisearchResponse $response = null)
    {
        if ($response) {
            $this->data = $response->getData();
        }
    }

    public static function fromArray(array $data): self
    {
        return (new self())->setData($data);
    }

    public function setData(array $data): self
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Relevancy between 0 and 1, when showRankingScore() was used.
     */
    public function getRankingScore(): ?float
    {
        return $this->data['_rankingScore'] ?? null;
    }

    /**
     * Details per ranking rule, when showRankingScoreDetails() was used.
     */
    public function getRankingScoreDetails(): ?array
    {
        return $this->data['_rankingScoreDetails'] ?? null;
    }

    /**
     * The highlighted and cropped attributes, when highlight() or crop() was used.
     */
    public function getFormatted(?string $attribute = null): mixed
    {
        if (is_null($attribute)) {
            return $this->data['_formatted'] ?? null;
        }

        return $this->data['_formatted'][$attribute] ?? null;
    }

    /**
     * Where the query terms were found, when showMatchesPosition() was used.
     */
    public function getMatchesPosition(): ?array
    {
        return $this->data['_matchesPosition'] ?? null;
    }

    /**
     * The embeddings per embedder, when retrieveVectors() was used.
     */
    public function getVectors(): ?array
    {
        return $this->data['_vectors'] ?? null;
    }

    /**
     * Distance in meters to the point used in orderByGeoDistance().
     */
    public function getGeoDistance(): ?int
    {
        return $this->data['_geoDistance'] ?? null;
    }

    /**
     * In a federated search: the index and query this hit came from.
     */
    public function getFederation(): ?array
    {
        return $this->data['_federation'] ?? null;
    }
}
