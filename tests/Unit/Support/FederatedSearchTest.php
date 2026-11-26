<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class FederatedSearchTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
    }

    public function testRequestData()
    {
        $data = Meilisearch::federation()
            ->addQuery(MeilisearchQuery::index('products')->search('shoe')->where('brand', '=', 'Nike')->setFacets(['brand'])->limit(5), 1.5)
            ->addQuery(MeilisearchQuery::index('articles')->search('shoe')->showRankingScore())
            ->limit(10, 20)
            ->facetsByIndex(['products' => ['brand']])
            ->mergeFacets(50)
            ->distinct('group')
            ->getRequestData();

        $this->assertSame(['limit' => 10, 'offset' => 20, 'facetsByIndex' => ['products' => ['brand']], 'mergeFacets' => ['maxValuesPerFacet' => 50], 'distinct' => 'group'], $data['federation']);

        $this->assertSame('products', $data['queries'][0]['indexUid']);
        $this->assertSame(["'brand' = 'Nike'"], $data['queries'][0]['filter']);
        $this->assertSame(['weight' => 1.5], $data['queries'][0]['federationOptions']);
        foreach (['limit', 'offset', 'page', 'hitsPerPage', 'facets'] as $key) {
            $this->assertArrayNotHasKey($key, $data['queries'][0]);
        }

        $this->assertTrue($data['queries'][1]['showRankingScore']);
        $this->assertArrayNotHasKey('federationOptions', $data['queries'][1]);
    }

    public function testEmptyFederationIsAnObject()
    {
        Http::fake(['*' => Http::response(['hits' => [['id' => 1, '_federation' => ['indexUid' => 'products', 'queriesPosition' => 0]]], 'estimatedTotalHits' => 1])]);

        $result = Meilisearch::federation()->addQuery(MeilisearchQuery::index('products'))->get();

        Http::assertSent(fn (Request $request) => str_contains($request->body(), '"federation":{}'));
        $this->assertSame('products', $result->first()->getFederation()['indexUid']);
        $this->assertSame(1, $result->totalCount());
    }
}
