<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class MeilisearchConnectorTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // additional setup
        app()->instance(
            'meilisearch',
            new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123])
        );
    }

    public function testSearchForFacetValues()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/*/facet-search' => Http::response(
                ['facetHits' => [['value' => 'Amazon', 'count' => 100], ['value' => 'Nika', 'count' => 200]]],
                200
            ),
            '*' => Http::response([], 500),
        ]);

        $response = Meilisearch::searchFacetValues("products", "brand", "a");

        Http::assertSent(function (Request $request) {
            return $request->url() == "http://meilisearch:7700/indexes/products/facet-search"
                && $request->data() == ['facetName' => 'brand', 'facetQuery' => 'a'];
        });

        $this->assertEquals(2, $response->count());
        $this->assertEquals('Amazon', $response[0]->getValue());
        $this->assertEquals('Nika', $response[1]->getValue());
    }

    public function testSearchableAttributes()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/*/search' => Http::response(
                ['hits' => [['id' => 1, 'title' => 'Nike Air 123'], ['id' => 2, 'title' => 'Nike Air M']]],
                200
            ),
            '*' => Http::response([], 500),
        ]);
        
        $mockQuery = $this->mock(MeilisearchQuery::class);
        $mockQuery->shouldReceive('shouldOrderRandomly')->andReturn(false);
        $mockQuery->shouldReceive('isSimilarQuery')->andReturn(false);
        $mockQuery->shouldReceive('shouldQueryForMetadata')->andReturn(false);
        $mockQuery->shouldReceive('getIndex')->andReturn('products');
        $mockQuery->shouldReceive('getMeilisearchDataForMainQuery')->andReturn([
            'q' => 'Nike Air',
            'attributesToSearchOn' => ['title', 'description']
        ]);

        $response = Meilisearch::searchDocuments($mockQuery);

        Http::assertSent(function (Request $request) {
            return $request->url() == "http://meilisearch:7700/indexes/products/search"
                && $request->data()['q'] == 'Nike Air'
                && $request->data()['attributesToSearchOn'] == ['title','description'];
        });

        $this->assertEquals(2, $response->count());
    }

    private function fakeSetting(string $setting, array $current): void
    {
        Http::fake(function (Request $request) use ($setting, $current) {
            if ($request->url() !== "http://meilisearch:7700/indexes/products/settings/".$setting) {
                return Http::response([], 500);
            }

            return $request->method() === 'GET'
                ? Http::response($current, 200)
                : Http::response(['taskUid' => 1, 'indexUid' => 'products', 'status' => 'enqueued'], 202);
        });
    }

    private function assertPutSent(string $setting, array $expected): void
    {
        Http::assertSent(function (Request $request) use ($setting, $expected) {
            return $request->method() === 'PUT'
                && $request->url() === "http://meilisearch:7700/indexes/products/settings/".$setting
                && $request->data() === $expected;
        });
    }

    private function assertNoPutSent(): void
    {
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PUT');
    }

    public function testSyncRankingRulesSavesNewOrderInGivenOrder()
    {
        $this->fakeSetting('ranking-rules', ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness']);

        $rules = ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness'];
        $task = Meilisearch::syncRankingRules('products', $rules);

        $this->assertNotNull($task);
        $this->assertPutSent('ranking-rules', $rules);
    }

    public function testSyncRankingRulesSkipsUpdateWhenUnchanged()
    {
        $rules = ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness'];
        $this->fakeSetting('ranking-rules', $rules);

        $this->assertNull(Meilisearch::syncRankingRules('products', $rules));
        $this->assertNoPutSent();
    }

    public function testSyncSearchableAttributesSavesNewOrderInGivenOrder()
    {
        $this->fakeSetting('searchable-attributes', ['brand', 'title', 'description']);

        $attributes = ['title', 'brand', 'description'];
        $task = Meilisearch::syncSearchableAttributes('products', $attributes);

        $this->assertNotNull($task);
        $this->assertPutSent('searchable-attributes', $attributes);
    }

    public function testSyncSearchableAttributesSkipsUpdateWhenUnchanged()
    {
        $attributes = ['title', 'brand', 'description'];
        $this->fakeSetting('searchable-attributes', $attributes);

        $this->assertNull(Meilisearch::syncSearchableAttributes('products', $attributes));
        $this->assertNoPutSent();
    }

    public function testSyncFilterableAttributesIgnoresOrder()
    {
        $this->fakeSetting('filterable-attributes', ['brand', 'color', 'size']);

        $this->assertNull(Meilisearch::syncFilterableAttributes('products', ['size', 'brand', 'color']));
        $this->assertNoPutSent();
    }

    public function testSyncFilterableAttributesSendsGivenListWhenChanged()
    {
        $this->fakeSetting('filterable-attributes', ['brand', 'color']);

        $attributes = ['size', 'brand', 'color'];
        $this->assertNotNull(Meilisearch::syncFilterableAttributes('products', $attributes));
        $this->assertPutSent('filterable-attributes', $attributes);
    }

    public function testSyncSortableAttributesIgnoresOrder()
    {
        $this->fakeSetting('sortable-attributes', ['price', 'created_at']);

        $this->assertNull(Meilisearch::syncSortableAttributes('products', ['created_at', 'price']));
        $this->assertNoPutSent();
    }
}
