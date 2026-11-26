<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature\Ms14;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class IndexManagementTest extends TestCase
{
    private const PREFIX = 'lm_test_';

    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector([
            'host' => 'http://meilisearch142:7700',
            'key' => 'test',
        ]));

        $this->cleanUp();
    }

    public function tearDown(): void
    {
        $this->cleanUp();

        parent::tearDown();
    }

    private function cleanUp(): void
    {
        $task = null;
        foreach (Meilisearch::getAllIndexes() as $index) {
            if (str_starts_with($index->getUid(), self::PREFIX)) {
                $task = Meilisearch::deleteIndex($index->getUid());
            }
        }

        $task?->wait(30);
    }

    public function testIndexesBeyondTheFirstPageAreFound()
    {
        for ($i = 1; $i <= 25; $i++) {
            $task = Meilisearch::createIndex(self::PREFIX . str_pad($i, 2, '0', STR_PAD_LEFT), 'id');
        }
        $task->wait(30);

        $uids = Meilisearch::getAllIndexes()->map(fn ($index) => $index->getUid());

        $this->assertSame(25, $uids->filter(fn ($uid) => str_starts_with($uid, self::PREFIX))->count());
        $this->assertTrue(Meilisearch::indexExists(self::PREFIX . '25'));
        $this->assertFalse(Meilisearch::indexExists(self::PREFIX . 'missing'));
        $this->assertSame('id', Meilisearch::getIndexInformation(self::PREFIX . '25')->getPrimaryKey());
    }

    public function testCopyIndexCopiesAllSettings()
    {
        $source = self::PREFIX . 'source';
        $copy = self::PREFIX . 'copy';

        Meilisearch::createIndex($source, 'sku')->wait(30);
        Meilisearch::updateSettings($source, [
            'rankingRules' => ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness'],
            'searchableAttributes' => ['title', 'brand'],
            'filterableAttributes' => ['brand'],
            'sortableAttributes' => ['price'],
            'synonyms' => ['phone' => ['smartphone']],
            'stopWords' => ['the'],
            'distinctAttribute' => 'brand',
            'pagination' => ['maxTotalHits' => 5000],
            'faceting' => ['maxValuesPerFacet' => 250],
        ])->wait(30);

        $this->assertTrue(Meilisearch::copyIndex($source, $copy));

        $this->assertSame('sku', Meilisearch::getIndexInformation($copy)->getPrimaryKey());
        $this->assertEquals(
            Meilisearch::getSettings($source)->getData(),
            Meilisearch::getSettings($copy)->getData()
        );
        $this->assertSame(
            ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness'],
            Meilisearch::getRankingRules($copy)->getData()
        );
    }

    public function testCopyIndexWithDefaultSettings()
    {
        $source = self::PREFIX . 'plain';
        $copy = self::PREFIX . 'plain_copy';

        Meilisearch::createIndex($source, 'id')->wait(30);

        $this->assertTrue(Meilisearch::copyIndex($source, $copy));
        $this->assertEquals(
            Meilisearch::getSettings($source)->getData(),
            Meilisearch::getSettings($copy)->getData()
        );
    }
}
