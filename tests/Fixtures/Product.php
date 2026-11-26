<?php

namespace Eelcol\LaravelMeilisearch\Tests\Fixtures;

use Eelcol\LaravelMeilisearch\Concerns\HasMeilisearchTextFilters;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasMeilisearchTextFilters;

    protected $guarded = [];

    public $timestamps = false;

    protected array $meilisearchTextFilters = [
        'title' => ['words', 'contains'],
    ];

    public function toMeilisearch(): array
    {
        return $this->attributesToArray();
    }
}
