<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class SearchTest extends TestCase
{
    private const INDEX = 'lm_test_search';

    public function setUp(): void
    {
        parent::setUp();

        $this->useRealMeilisearch();

        if (Meilisearch::indexExists(self::INDEX)) {
            Meilisearch::deleteIndex(self::INDEX)->wait(60);
        }

        Meilisearch::createIndex(self::INDEX, 'id')->wait(60);

        $settings = [
            'filterableAttributes' => ['brand', 'price', 'date', 'group', '_geo'],
            'sortableAttributes' => ['price', '_geo'],
            'searchableAttributes' => ['title', 'description'],
        ];

        if ($this->serverSupports('1.22')) {
            $settings['filterableAttributes'][] = '_geojson';
        }

        if ($this->serverSupports('1.13')) {
            $settings['embedders'] = ['manual' => ['source' => 'userProvided', 'dimensions' => 3]];
        }

        Meilisearch::updateSettings(self::INDEX, $settings)->wait(60);

        $documents = [
            ['id' => 1, 'title' => 'Red running shoe', 'description' => 'A light shoe for long runs', 'brand' => 'Nike', 'price' => 100, 'date' => '2024-02-10', 'group' => 'a', '_geo' => ['lat' => 52.3702, 'lng' => 4.8952], 'vector' => [1, 0, 0]],
            ['id' => 2, 'title' => 'Blue running shoe', 'description' => 'Comfortable shoe', 'brand' => 'Adidas', 'price' => 80, 'date' => '2024-05-01', 'group' => 'a', '_geo' => ['lat' => 52.0907, 'lng' => 5.1214], 'vector' => [0.9, 0.1, 0]],
            ['id' => 3, 'title' => 'Winter jacket', 'description' => 'Warm jacket for cold days', 'brand' => 'Nike', 'price' => 250, 'date' => '2023-11-20', 'group' => 'b', '_geo' => ['lat' => 51.9244, 'lng' => 4.4777], 'vector' => [0, 1, 0]],
            ['id' => 4, 'title' => 'Rain jacket', 'description' => 'Keeps you dry', 'brand' => 'Puma', 'price' => 120, 'date' => '2024-08-15', 'group' => 'b', '_geo' => ['lat' => 50.8503, 'lng' => 4.3517], 'vector' => [0, 0.9, 0.1]],
        ];

        foreach ($documents as &$document) {
            $vector = $document['vector'];
            unset($document['vector']);

            if ($this->serverSupports('1.13')) {
                $document['_vectors'] = ['manual' => $vector];
            }

            if ($this->serverSupports('1.22')) {
                $document['_geojson'] = ['type' => 'Point', 'coordinates' => [$document['_geo']['lng'], $document['_geo']['lat']]];
            }
        }

        Meilisearch::addDocuments(self::INDEX, $documents)->wait(60);
    }

    public function tearDown(): void
    {
        Meilisearch::deleteIndex(self::INDEX)->wait(60);

        parent::tearDown();
    }

    private function serverSupports(string $version): bool
    {
        return version_compare(ltrim(Meilisearch::getVersion(), 'v'), $version, '>=');
    }

    private function ids($result): array
    {
        return $result->map(fn ($document) => $document['id'])->values()->all();
    }

    public function testRankingScoreHighlightAndSelect()
    {
        $result = MeilisearchQuery::index(self::INDEX)
            ->search('running')
            ->select(['id', 'title'])
            ->showRankingScore()
            ->highlight(['title'])
            ->showMatchesPosition()
            ->get();

        $this->assertSame([1, 2], $this->ids($result->sortBy('id')));

        $first = $result->first();
        $this->assertGreaterThan(0, $first->getRankingScore());
        $this->assertLessThanOrEqual(1, $first->getRankingScore());
        $this->assertStringContainsString('<em>running</em>', $first->getFormatted('title'));
        $this->assertNotEmpty($first->getMatchesPosition());
        $this->assertArrayNotHasKey('brand', $first->getData());
        $this->assertIsInt($result->getProcessingTimeMs());
    }

    public function testMatchingStrategies()
    {
        $this->assertCount(2, MeilisearchQuery::index(self::INDEX)->search('shoe red')->matchingStrategy('last')->get());
        $this->assertSame([1], $this->ids(MeilisearchQuery::index(self::INDEX)->search('shoe red')->matchingStrategy('all')->get()));
    }

    public function testFilters()
    {
        $this->assertSame([2, 1], $this->ids(MeilisearchQuery::index(self::INDEX)->whereBetween('price', [80, 100])->orderBy('price')->get()));
        $this->assertSame([3], $this->ids(MeilisearchQuery::index(self::INDEX)->where('brand', '=', 'Nike')->whereRaw('price > 200')->get()));
        $this->assertCount(4, MeilisearchQuery::index(self::INDEX)->whereExists('brand')->get());

        $nearby = MeilisearchQuery::index(self::INDEX)
            ->whereGeoRadius(52.37, 4.89, 50000)
            ->orderByGeoDistance(52.37, 4.89)
            ->get();
        $this->assertSame([1, 2], $this->ids($nearby));
        $this->assertLessThan(1000, $nearby->first()->getGeoDistance());

        $box = MeilisearchQuery::index(self::INDEX)->whereGeoBoundingBox([52.5, 5.2], [52.0, 4.8])->get();
        $this->assertSame([1, 2], $this->ids($box->sortBy('id')));
    }

    public function testFacetValuesWithFilters()
    {
        $values = MeilisearchQuery::index(self::INDEX)->where('price', '<', 200)->facetValues('brand');

        $this->assertEqualsCanonicalizing(['Nike', 'Adidas', 'Puma'], $values->map(fn ($value) => $value->getValue())->all());
    }

    public function testFeaturesOfMeilisearch19()
    {
        if (!$this->serverSupports('1.9')) {
            $this->markTestSkipped('Requires Meilisearch 1.9');
        }

        $this->assertCount(2, MeilisearchQuery::index(self::INDEX)->distinct('group')->get());
        $this->assertNotEmpty(MeilisearchQuery::index(self::INDEX)->search('jacket')->matchingStrategy('frequency')->get());
        $this->assertCount(0, MeilisearchQuery::index(self::INDEX)->search('running')->rankingScoreThreshold(1.0)->whereRaw('price > 1000')->get());
    }

    public function testRankingScoreDetailsAndLocales()
    {
        if (!$this->serverSupports('1.10')) {
            $this->markTestSkipped('Requires Meilisearch 1.10');
        }

        $result = MeilisearchQuery::index(self::INDEX)->search('jacket')->showRankingScoreDetails()->locales(['eng'])->get();

        $this->assertArrayHasKey('words', $result->first()->getRankingScoreDetails());
    }

    public function testHybridAndSimilarSearch()
    {
        if (!$this->serverSupports('1.13')) {
            $this->markTestSkipped('Requires Meilisearch 1.13');
        }

        $result = MeilisearchQuery::index(self::INDEX)
            ->vector([0, 1, 0])
            ->hybrid('manual', 1.0)
            ->retrieveVectors()
            ->limit(2)
            ->get();

        $this->assertSame([3, 4], $this->ids($result));
        $this->assertArrayHasKey('manual', $result->first()->getVectors());
        $this->assertSame(2, $result->getSemanticHitCount());

        $similar = MeilisearchQuery::index(self::INDEX)->similarTo(1, 'manual')->showRankingScore()->limit(1)->get();
        $this->assertSame([2], $this->ids($similar));
        $this->assertGreaterThan(0.9, $similar->first()->getRankingScore());
    }

    public function testFeaturesOfLaterVersions()
    {
        if ($this->serverSupports('1.15')) {
            $this->assertSame([1, 2], $this->ids(MeilisearchQuery::index(self::INDEX)->whereBetween('date', ['2024-01', '2024-06'])->orderBy('price', 'desc')->get()));
        }

        if ($this->serverSupports('1.17')) {
            $this->assertSame([1, 2], $this->ids(MeilisearchQuery::index(self::INDEX)->whereStartsWith('date', '2024-0')->whereNotStartsWith('date', '2024-08')->orderBy('price', 'desc')->get()));
        }

        if ($this->serverSupports('1.22')) {
            $polygon = MeilisearchQuery::index(self::INDEX)->whereGeoPolygon([[52.5, 4.7], [52.5, 5.3], [51.9, 5.3], [51.9, 4.7]])->get();
            $this->assertSame([1, 2], $this->ids($polygon->sortBy('id')));
        }

        if ($this->serverSupports('1.35')) {
            $this->assertIsArray(MeilisearchQuery::index(self::INDEX)->search('shoe')->showPerformanceDetails()->get()->getPerformanceDetails());
        }

        $this->assertTrue(true);
    }
}
