<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class FederatedSearchTest extends TestCase
{
    private const PRODUCTS = 'lm_test_fed_products';
    private const ARTICLES = 'lm_test_fed_articles';

    public function setUp(): void
    {
        parent::setUp();

        $this->useRealMeilisearch();
        $this->requiresMeilisearch('1.10');

        foreach ([self::PRODUCTS, self::ARTICLES] as $index) {
            if (Meilisearch::indexExists($index)) {
                Meilisearch::deleteIndex($index)->wait(60);
            }
            Meilisearch::createIndex($index, 'id')->wait(60);
            Meilisearch::updateSettings($index, ['filterableAttributes' => ['type', 'group']])->wait(60);
        }

        Meilisearch::addDocuments(self::PRODUCTS, [
            ['id' => 1, 'title' => 'Running shoe', 'type' => 'shoe', 'group' => 'x'],
            ['id' => 2, 'title' => 'Winter jacket', 'type' => 'jacket', 'group' => 'y'],
        ])->wait(60);

        Meilisearch::addDocuments(self::ARTICLES, [
            ['id' => 10, 'title' => 'How to choose a running shoe', 'type' => 'guide', 'group' => 'x'],
            ['id' => 11, 'title' => 'Washing your jacket', 'type' => 'guide', 'group' => 'z'],
        ])->wait(60);
    }

    public function tearDown(): void
    {
        foreach ([self::PRODUCTS, self::ARTICLES] as $index) {
            if (Meilisearch::indexExists($index)) {
                Meilisearch::deleteIndex($index)->wait(60);
            }
        }

        parent::tearDown();
    }

    private function serverSupports(string $version): bool
    {
        return version_compare(ltrim(Meilisearch::getVersion(), 'v'), $version, '>=');
    }

    public function testFederatedSearchOverTwoIndexes()
    {
        $result = Meilisearch::federation()
            ->addQuery(MeilisearchQuery::index(self::PRODUCTS)->search('running shoe'))
            ->addQuery(MeilisearchQuery::index(self::ARTICLES)->search('running shoe'), 0.1)
            ->limit(10)
            ->get();

        $this->assertCount(2, $result);
        // the low weight of the articles query puts the product first
        $this->assertSame(self::PRODUCTS, $result->first()->getFederation()['indexUid']);
        $this->assertSame(self::ARTICLES, $result->last()->getFederation()['indexUid']);
    }

    public function testFacetsByIndexAndMergedFacets()
    {
        if (!$this->serverSupports('1.11')) {
            $this->markTestSkipped('Requires Meilisearch 1.11');
        }

        $result = Meilisearch::federation()
            ->addQuery(MeilisearchQuery::index(self::PRODUCTS))
            ->addQuery(MeilisearchQuery::index(self::ARTICLES))
            ->facetsByIndex([self::PRODUCTS => ['type'], self::ARTICLES => ['type']])
            ->get();

        $this->assertSame(['jacket' => 1, 'shoe' => 1], $result->getFacetsByIndex()[self::PRODUCTS]['distribution']['type']);

        $merged = Meilisearch::federation()
            ->addQuery(MeilisearchQuery::index(self::PRODUCTS))
            ->addQuery(MeilisearchQuery::index(self::ARTICLES))
            ->facetsByIndex([self::PRODUCTS => ['type'], self::ARTICLES => ['type']])
            ->mergeFacets()
            ->get();

        $this->assertSame(['guide' => 2, 'jacket' => 1, 'shoe' => 1], $merged->getFacetsDistribution()['type']);
    }

    public function testPageAndDistinct()
    {
        if ($this->serverSupports('1.34')) {
            $page = Meilisearch::federation()
                ->addQuery(MeilisearchQuery::index(self::PRODUCTS))
                ->addQuery(MeilisearchQuery::index(self::ARTICLES))
                ->page(1, 3)
                ->get();

            $this->assertCount(3, $page);
            $this->assertSame(4, $page->totalCount());
            $this->assertTrue($page->hasNextPage());
        }

        if ($this->serverSupports('1.40')) {
            $distinct = Meilisearch::federation()
                ->addQuery(MeilisearchQuery::index(self::PRODUCTS))
                ->addQuery(MeilisearchQuery::index(self::ARTICLES))
                ->distinct('group')
                ->get();

            $this->assertCount(3, $distinct);
        }

        $this->assertTrue(true);
    }
}
