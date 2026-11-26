<?php

namespace Eelcol\LaravelMeilisearch\Concerns;

/**
 * Add this trait to an Eloquent model to generate the fields for text filters
 * (whereHasWords, whereContains, ...) whenever the model is sent to Meilisearch.
 *
 *     class Product extends Model
 *     {
 *         use HasMeilisearchTextFilters;
 *
 *         protected array $meilisearchTextFilters = [
 *             'title' => ['words', 'contains'],
 *         ];
 *     }
 *
 * The attributes must be present in the data that is sent to Meilisearch
 * (the result of toMeilisearch(), toSearchableArray() or toArray()).
 */
trait HasMeilisearchTextFilters
{
    /**
     * Override this method instead of the property for a dynamic declaration.
     *
     * @return array<string, array<string>|string>|array<string>
     */
    public function getMeilisearchTextFilters(): array
    {
        return property_exists($this, 'meilisearchTextFilters') ? $this->meilisearchTextFilters : [];
    }
}
