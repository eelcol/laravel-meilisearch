<?php

namespace Eelcol\LaravelMeilisearch\Connector\Collections;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchDocument;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchCollection;
use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<MeilisearchDocument>
 */
class MeilisearchDocumentsCollection extends MeilisearchCollection
{
    protected string $index;
    protected ?int $totalPages;
    protected ?int $currentPage;
    protected ?int $hitsPerPage;
    protected ?int $totalHits;

    public function __construct(string $index, MeilisearchResponse $results)
    {
        $this->index = $index;
        $this->totalPages = $results->getTotalPages();
        $this->currentPage = $results->getCurrentPage();
        $this->hitsPerPage = $results->getHitsPerPage();
        $this->totalHits = $results->getTotalHits();

        $data = [];
        foreach ($results as $item) {
            $data[] = MeilisearchDocument::fromArray(TextFilters::strip($item));
        }

        $this->data = collect($data);
        return $this->data;
    }

    public function hasNextPage(): bool
    {
        return $this->totalPages && $this->currentPage < $this->totalPages;
    }

    public function totalCount(): int
    {
        return $this->totalHits ?? 0;
    }

    public function currentPage(): int
    {
        return $this->currentPage ?? 1;
    }

    public function getNextPage(): self
    {
        // the documents routes paginate with offset and limit
        return Meilisearch::getDocuments($this->index, [
            'offset' => $this->currentPage() * $this->hitsPerPage,
            'limit' => $this->hitsPerPage,
        ]);
    }
}