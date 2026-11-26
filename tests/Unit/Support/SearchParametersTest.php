<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Exceptions\OrWhereTopLevelNotSupported;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class SearchParametersTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
    }

    public function testSearchParametersAreSent()
    {
        $data = MeilisearchQuery::index('products')
            ->search('phone')
            ->select(['id', 'title'])
            ->showRankingScore()
            ->showRankingScoreDetails()
            ->rankingScoreThreshold(0.5)
            ->matchingStrategy('frequency')
            ->distinct('product_group')
            ->locales(['nld'])
            ->highlight(['title'], '<b>', '</b>')
            ->crop(['description'], 10)
            ->showMatchesPosition()
            ->showPerformanceDetails()
            ->hybrid('default', 0.7)
            ->retrieveVectors()
            ->withParameters(['someNewParameter' => true])
            ->getMeilisearchDataForMainQuery();

        $this->assertSame('phone', $data['q']);
        $this->assertSame(['id', 'title'], $data['attributesToRetrieve']);
        $this->assertTrue($data['showRankingScore']);
        $this->assertTrue($data['showRankingScoreDetails']);
        $this->assertSame(0.5, $data['rankingScoreThreshold']);
        $this->assertSame('frequency', $data['matchingStrategy']);
        $this->assertSame('product_group', $data['distinct']);
        $this->assertSame(['nld'], $data['locales']);
        $this->assertSame(['title'], $data['attributesToHighlight']);
        $this->assertSame('<b>', $data['highlightPreTag']);
        $this->assertSame('</b>', $data['highlightPostTag']);
        $this->assertSame(['description'], $data['attributesToCrop']);
        $this->assertSame(10, $data['cropLength']);
        $this->assertArrayNotHasKey('cropMarker', $data);
        $this->assertTrue($data['showMatchesPosition']);
        $this->assertTrue($data['showPerformanceDetails']);
        $this->assertSame(['embedder' => 'default', 'semanticRatio' => 0.7], $data['hybrid']);
        $this->assertTrue($data['retrieveVectors']);
        $this->assertTrue($data['someNewParameter']);
    }

    public function testInvalidParametersAreRejected()
    {
        $this->expectException(InvalidArgumentException::class);
        MeilisearchQuery::index('products')->matchingStrategy('some');
    }

    public function testMatchingParametersAreUsedForDisjunctiveFacets()
    {
        $queries = MeilisearchQuery::index('products')
            ->search('phone')
            ->matchingStrategy('all')
            ->locales(['eng'])
            ->showRankingScore()
            ->searchOnAttributes(['title'])
            ->keepFacetsInMetadata(fn ($q) => $q->where('color', '=', 'red'))
            ->setFacets(['color'])
            ->getMeilisearchDataForMetadataQueries();

        $this->assertCount(1, $queries);
        $this->assertSame('all', $queries[0]['matchingStrategy']);
        $this->assertSame(['eng'], $queries[0]['locales']);
        $this->assertSame(['title'], $queries[0]['attributesToSearchOn']);
        $this->assertArrayNotHasKey('showRankingScore', $queries[0]);
    }

    public function testAdvancedFilters()
    {
        $filters = MeilisearchQuery::index('products')
            ->whereStartsWith('title', "it's")
            ->whereNotStartsWith('title', 'b')
            ->whereExists('price')
            ->whereNotExists('discount')
            ->whereBetween('price', [10, 99.5])
            ->whereBetween('date', ['2024-01', '2024-06'])
            ->whereGeoRadius(52.37, 4.89, 2000)
            ->whereGeoBoundingBox([52.4, 5.0], [52.3, -4.8])
            ->whereGeoPolygon([[52.4, 4.8], [52.4, 5.0], [52.3, 4.9]])
            ->whereRaw('stock > 0')
            ->where(function ($q) {
                $q->whereRaw('a = 1')->orWhereRaw('b = 2');
            })
            ->getSearchFilters();

        $this->assertSame([
            "'title' STARTS WITH 'it\\'s'",
            "'title' NOT STARTS WITH 'b'",
            "'price' EXISTS",
            "'discount' NOT EXISTS",
            "'price' 10 TO 99.5",
            "'date' '2024-01' TO '2024-06'",
            '_geoRadius(52.37, 4.89, 2000)',
            '_geoBoundingBox([52.4, 5], [52.3, -4.8])',
            '_geoPolygon([52.4, 4.8], [52.4, 5], [52.3, 4.9])',
            'stock > 0',
            '(a = 1 OR b = 2)',
        ], $filters);

        $this->assertSame(
            ['_geoPoint(52.37, 4.89):asc'],
            MeilisearchQuery::index('products')->orderByGeoDistance(52.37, 4.89)->getSearchOrdering()
        );
    }

    public function testOrWhereRawNeedsClosure()
    {
        $this->expectException(OrWhereTopLevelNotSupported::class);
        MeilisearchQuery::index('products')->orWhereRaw('a = 1');
    }

    public function testSimilarQueryUsesSimilarEndpoint()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/products/similar' => Http::response(['hits' => [['id' => 2, '_rankingScore' => 0.9]], 'id' => 1]),
            '*' => Http::response([], 500),
        ]);

        $result = MeilisearchQuery::index('products')
            ->similarTo(1, 'default')
            ->where('brand', '=', 'Nike')
            ->showRankingScore()
            ->highlight()
            ->limit(5)
            ->get();

        Http::assertSent(fn (Request $request) => $request->url() === 'http://meilisearch:7700/indexes/products/similar'
            && $request->data() === [
                'id' => 1,
                'embedder' => 'default',
                'filter' => ["'brand' = 'Nike'"],
                'limit' => 5,
                'offset' => 0,
                'showRankingScore' => true,
            ]);

        $this->assertSame(0.9, $result->first()->getRankingScore());
    }

    public function testFacetValuesUseQueryFilters()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/products/facet-search' => Http::response(['facetHits' => [['value' => 'Nike', 'count' => 3]]]),
        ]);

        $values = MeilisearchQuery::index('products')
            ->search('shoe')
            ->where('color', '=', 'red')
            ->matchingStrategy('all')
            ->facetValues('brand', 'ni', true);

        Http::assertSent(fn (Request $request) => $request->data() === [
            'facetName' => 'brand',
            'facetQuery' => 'ni',
            'q' => 'shoe',
            'filter' => ["'color' = 'red'"],
            'matchingStrategy' => 'all',
            'exhaustiveFacetCount' => true,
        ]);

        $this->assertSame('Nike', $values[0]->getValue());
    }
}
