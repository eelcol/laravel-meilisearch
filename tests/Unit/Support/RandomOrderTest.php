<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class RandomOrderTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
    }

    private function hit(int $id): array
    {
        return ['indexUid' => 'products', 'hits' => [['id' => $id]], 'page' => $id, 'hitsPerPage' => 1, 'totalHits' => 3, 'totalPages' => 3];
    }

    public function testMultiSearchResultsWithoutFacetDistribution()
    {
        // Meilisearch 1.47+ leaves out facetDistribution when a query asks for no facets
        Http::fake([
            'http://meilisearch:7700/indexes/products/search' => Http::response(['hits' => [['id' => 1]], 'totalHits' => 3, 'page' => 1, 'hitsPerPage' => 1, 'totalPages' => 3]),
            'http://meilisearch:7700/multi-search' => Http::response(['results' => [$this->hit(1), $this->hit(2), $this->hit(3)]]),
        ]);

        $result = MeilisearchQuery::index('products')->inRandomOrder()->limit(3)->get();

        $this->assertCount(3, $result);
        $this->assertSame([], $result->getFacetsDistribution());
    }

    public function testEveryPositionIsAValidPage()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/products/search' => Http::response(['hits' => [['id' => 1]], 'totalHits' => 3, 'page' => 1, 'hitsPerPage' => 1, 'totalPages' => 3]),
            'http://meilisearch:7700/multi-search' => Http::response(['results' => [$this->hit(1), $this->hit(2), $this->hit(3)]]),
        ]);

        MeilisearchQuery::index('products')->inRandomOrder()->limit(3)->get();

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'http://meilisearch:7700/multi-search') {
                return false;
            }

            $pages = array_column($request->data()['queries'], 'page');
            sort($pages);

            // positions 0, 1 and 2 are pages 1, 2 and 3: page 0 does not exist
            return $pages === [1, 2, 3];
        });
    }
}
