<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Exceptions\DocumentNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class OperationsTest extends TestCase
{
    private const PREFIX = 'lm_test_ops_';

    public function setUp(): void
    {
        parent::setUp();

        $this->useRealMeilisearch();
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

        $task?->wait(60);
    }

    private function serverSupports(string $version): bool
    {
        return version_compare(ltrim(Meilisearch::getVersion(), 'v'), $version, '>=');
    }

    private function createIndexWithDocuments(string $name): string
    {
        $index = self::PREFIX . $name;
        Meilisearch::createIndex($index, 'sku')->wait(60);
        Meilisearch::updateSettings($index, ['sortableAttributes' => ['price'], 'filterableAttributes' => ['price']])->wait(60);
        Meilisearch::addDocuments($index, [
            ['sku' => 'a-1', 'title' => 'First', 'price' => 30],
            ['sku' => 'b-2', 'title' => 'Second', 'price' => 10],
            ['sku' => 'c-3', 'title' => 'Third', 'price' => 20],
        ])->wait(60);

        return $index;
    }

    public function testDocumentOperations()
    {
        $index = $this->createIndexWithDocuments('documents');

        Meilisearch::updateDocuments($index, [['sku' => 'a-1', 'price' => 35]])->wait(60);
        $document = Meilisearch::getDocument($index, 'a-1');
        $this->assertSame('First', $document['title']);
        $this->assertSame(35, $document['price']);

        $this->assertSame(['sku' => 'a-1'], Meilisearch::getDocument($index, 'a-1', ['fields' => ['sku']])->getData());

        Meilisearch::deleteDocument($index, 'a-1')->wait(60);
        try {
            Meilisearch::getDocument($index, 'a-1');
            $this->fail('Expected DocumentNotFound');
        } catch (DocumentNotFound $e) {
            $this->assertSame(404, $e->getHttpStatus());
        }

        Meilisearch::deleteDocuments($index, ['b-2'])->wait(60);
        $this->assertCount(1, Meilisearch::getDocuments($index));

        Meilisearch::deleteAllDocuments($index)->wait(60);
        $this->assertCount(0, Meilisearch::getDocuments($index));

        // primary key on the first documents of an index without primary key
        $other = self::PREFIX . 'no_key';
        Meilisearch::createIndex($other)->wait(60);
        Meilisearch::updatePrimaryKey($other, 'code')->wait(60);
        Meilisearch::addDocuments($other, [['code' => 'x', 'id' => 5]])->wait(60);
        $this->assertSame('code', Meilisearch::getIndexInformation($other)->getPrimaryKey());
    }

    public function testDocumentOptionsOfNewerVersions()
    {
        $index = $this->createIndexWithDocuments('doc_options');

        if ($this->serverSupports('1.14')) {
            $this->assertCount(2, Meilisearch::getDocuments($index, ['ids' => ['a-1', 'c-3']]));
        }

        if ($this->serverSupports('1.16')) {
            $sorted = Meilisearch::getDocuments($index, ['sort' => ['price:asc']]);
            $this->assertSame(['b-2', 'c-3', 'a-1'], $sorted->map(fn ($document) => $document['sku'])->all());
        }

        if ($this->serverSupports('1.26')) {
            $task = Meilisearch::addDocuments($index, [['sku' => 'd-4', 'price' => 1]], ['customMetadata' => 'import-42']);
            $task->wait(60);
            $this->assertSame('import-42', $task->getData()['customMetadata']);
        }

        if ($this->serverSupports('1.31')) {
            Meilisearch::updateDocuments($index, [['sku' => 'new', 'price' => 1], ['sku' => 'c-3', 'price' => 21]], ['skipCreation' => true])->wait(60);
            $this->assertSame(21, Meilisearch::getDocument($index, 'c-3')['price']);
            $this->expectException(DocumentNotFound::class);
            Meilisearch::getDocument($index, 'new');
        }

        $this->assertTrue(true);
    }

    public function testIndexOperations()
    {
        $a = $this->createIndexWithDocuments('swap_a');
        $b = self::PREFIX . 'swap_b';
        Meilisearch::createIndex($b, 'sku')->wait(60);

        Meilisearch::swapIndex($a, $b)->wait(60);
        $this->assertCount(0, Meilisearch::getDocuments($a));
        $this->assertCount(3, Meilisearch::getDocuments($b));

        if ($this->serverSupports('1.18')) {
            $renamed = self::PREFIX . 'renamed';
            Meilisearch::renameIndex($b, $renamed)->wait(60);
            $this->assertFalse(Meilisearch::indexExists($b));
            $this->assertCount(3, Meilisearch::getDocuments($renamed));

            $target = self::PREFIX . 'rename_target';
            Meilisearch::swapIndex($renamed, $target, rename: true)->wait(60);
            $this->assertTrue(Meilisearch::indexExists($target));
            $this->assertFalse(Meilisearch::indexExists($renamed));
        }

        if ($this->serverSupports('1.23')) {
            $task = Meilisearch::compactIndex($a);
            $task->wait(60);
            $this->assertTrue($task->isSucceeded());
        }

        if ($this->serverSupports('1.33')) {
            $fields = collect(Meilisearch::getIndexFields($this->createIndexWithDocuments('fields')));
            $this->assertEqualsCanonicalizing(['sku', 'title', 'price'], $fields->pluck('name')->all());
        }

        $this->assertTrue(true);
    }

    public function testTasksAndBatches()
    {
        $index = $this->createIndexWithDocuments('tasks');

        $tasks = Meilisearch::getTasks(['indexUids' => [$index], 'statuses' => ['succeeded'], 'limit' => 2]);
        $this->assertCount(2, $tasks);
        $this->assertSame($index, $tasks->first()->getIndexUid());

        if ($this->serverSupports('1.12')) {
            $oldest = Meilisearch::getTasks(['indexUids' => [$index], 'reverse' => true, 'limit' => 1]);
            $this->assertSame('indexCreation', $oldest->first()->getType());

            $batches = Meilisearch::getBatches(['indexUids' => [$index], 'limit' => 1]);
            $this->assertCount(1, $batches);
            $this->assertSame($batches[0]['uid'], Meilisearch::getBatch($batches[0]['uid'])['uid']);
        }

        $task = Meilisearch::deleteTasks(['uids' => [$tasks->last()->getUid()], 'indexUids' => [$index]]);
        $task->wait(60);
        $this->assertSame('taskDeletion', $task->getType());

        $cancel = Meilisearch::cancelTasks(['statuses' => ['enqueued'], 'indexUids' => [$index]]);
        $cancel->wait(60);
        $this->assertSame('taskCancelation', $cancel->getType());

        $this->expectException(\InvalidArgumentException::class);
        Meilisearch::cancelTasks([]);
    }

    public function testInstanceOperations()
    {
        $this->assertArrayHasKey('indexes', Meilisearch::getStats()->getData());

        if ($this->serverSupports('1.44')) {
            $index = $this->createIndexWithDocuments('stats');
            $this->assertIsString(Meilisearch::getStats($index, ['sizeFormat' => 'human'])['rawDocumentDbSize']);
        }

        $dump = Meilisearch::createDump();
        $dump->wait(120);
        $this->assertSame('dumpCreation', $dump->getType());

        if ($this->serverSupports('1.17')) {
            $webhook = Meilisearch::createWebhook('https://example.com/meilisearch', ['X-Token' => 'secret']);
            $this->assertSame('https://example.com/meilisearch', Meilisearch::getWebhook($webhook['uuid'])['url']);

            Meilisearch::updateWebhook($webhook['uuid'], ['url' => 'https://example.com/other']);
            $this->assertSame('https://example.com/other', Meilisearch::getWebhook($webhook['uuid'])['url']);
            $this->assertContains($webhook['uuid'], array_column(Meilisearch::getWebhooks(), 'uuid'));

            Meilisearch::deleteWebhook($webhook['uuid']);
            $this->assertNotContains($webhook['uuid'], array_column(Meilisearch::getWebhooks(), 'uuid'));
        }
    }

    public function testApiKeys()
    {
        try {
            $key = Meilisearch::createKey(['search'], [self::PREFIX . '*'], null, ['name' => 'Search key']);
        } catch (MeilisearchApiException $e) {
            if ($e->getErrorCode() === 'missing_master_key') {
                $this->markTestSkipped('Meilisearch runs without a master key');
            }

            throw $e;
        }

        $this->assertSame(['search'], $key['actions']);

        Meilisearch::updateKey($key['uid'], ['description' => 'Only search']);
        $this->assertSame('Only search', Meilisearch::getKey($key['uid'])['description']);
        $this->assertContains($key['uid'], array_column(Meilisearch::getKeys(['limit' => 1000])->getData(), 'uid'));

        Meilisearch::deleteKey($key['uid']);
        $this->assertNotContains($key['uid'], array_column(Meilisearch::getKeys(['limit' => 1000])->getData(), 'uid'));
    }
}
