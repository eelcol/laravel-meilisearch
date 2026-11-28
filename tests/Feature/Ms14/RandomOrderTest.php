<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature\Ms14;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchMultiSearch;
use Eelcol\LaravelMeilisearch\Exceptions\NotEnoughDocumentsToOrderRandomly;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class RandomOrderTest extends TestCase
{
    private const INDEX = 'lm_test_random';

    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector([
            'host' => getenv('MEILISEARCH_TEST_HOST') ?: 'http://meilisearch142:7700',
            'key' => 'test',
        ]));

        if (Meilisearch::indexExists(self::INDEX)) {
            Meilisearch::deleteIndex(self::INDEX)->wait(60);
        }

        Meilisearch::createIndex(self::INDEX, 'id')->wait(60);
        Meilisearch::updateSettings(self::INDEX, ['filterableAttributes' => ['type']])->wait(60);
        Meilisearch::addDocuments(self::INDEX, array_map(
            fn ($id) => ['id' => $id, 'type' => $id <= 6 ? 'a' : 'b'],
            range(1, 8)
        ))->wait(60);
    }

    public function tearDown(): void
    {
        Meilisearch::deleteIndex(self::INDEX)->wait(60);

        parent::tearDown();
    }

    public function testEveryDocumentCanBePickedExactlyOnce()
    {
        // asking for all documents in random order must return every document once,
        // which fails when position 0 is requested as page 0
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ids = MeilisearchQuery::index(self::INDEX)
                ->where('type', '=', 'a')
                ->inRandomOrder()
                ->limit(6)
                ->get()
                ->map(fn ($document) => $document['id'])
                ->sort()
                ->values()
                ->all();

            $this->assertSame([1, 2, 3, 4, 5, 6], $ids);
        }
    }

    public function testNotEnoughDocuments()
    {
        $this->expectException(NotEnoughDocumentsToOrderRandomly::class);

        MeilisearchQuery::index(self::INDEX)->where('type', '=', 'b')->inRandomOrder()->limit(5)->get();
    }

    public function testMultiSearchWithoutFacets()
    {
        $result = (new MeilisearchMultiSearch())
            ->addQuery(MeilisearchQuery::index(self::INDEX)->where('type', '=', 'a')->limit(2))
            ->addQuery(MeilisearchQuery::index(self::INDEX)->where('type', '=', 'b')->limit(2))
            ->perform();

        $this->assertCount(4, $result);
        $this->assertSame([], $result->getFacetsDistribution());
    }
}
