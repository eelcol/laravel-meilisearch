<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchTask;
use Eelcol\LaravelMeilisearch\Exceptions\IndexNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\TaskTimedOut;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class IndexAndTaskTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance(
            'meilisearch',
            new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123])
        );
    }

    private function index(int $i): array
    {
        return ['uid' => 'index_' . $i, 'primaryKey' => 'id', 'createdAt' => '2026-01-01T00:00:00Z', 'updatedAt' => '2026-01-01T00:00:00Z'];
    }

    public function testGetAllIndexesFetchesEveryPage()
    {
        $all = array_map(fn ($i) => $this->index($i), range(1, 130));

        Http::fake(function (Request $request) use ($all) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
            $offset = (int) ($query['offset'] ?? 0);
            $limit = (int) ($query['limit'] ?? 20);

            return Http::response([
                'results' => array_slice($all, $offset, $limit),
                'offset' => $offset,
                'limit' => $limit,
                'total' => count($all),
            ]);
        });

        $indexes = Meilisearch::getAllIndexes();

        $this->assertCount(130, $indexes);
        $this->assertSame('index_130', $indexes->last()->getUid());
        Http::assertSentCount(2);
    }

    public function testIndexExistsQueriesTheIndexDirectly()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/existing' => Http::response($this->index(1)),
            'http://meilisearch:7700/indexes/missing' => Http::response([
                'message' => 'Index `missing` not found.',
                'code' => 'index_not_found',
                'type' => 'invalid_request',
                'link' => 'https://docs.meilisearch.com/errors#index_not_found',
            ], 404),
            '*' => Http::response([], 500),
        ]);

        $this->assertTrue(Meilisearch::indexExists('existing'));
        $this->assertFalse(Meilisearch::indexExists('missing'));

        $this->expectException(IndexNotFound::class);
        Meilisearch::getIndexInformation('missing');
    }

    public function testWaitThrowsAfterTimeout()
    {
        Http::fake([
            'http://meilisearch:7700/tasks/7' => Http::response(['uid' => 7, 'status' => 'processing']),
            '*' => Http::response([], 500),
        ]);

        $task = MeilisearchTask::fromArray(['taskUid' => 7, 'status' => 'enqueued']);

        $start = microtime(true);
        try {
            $task->wait(0.3, 50);
            $this->fail('Expected TaskTimedOut');
        } catch (TaskTimedOut $e) {
            $this->assertStringContainsString('Task 7', $e->getMessage());
        }

        $this->assertLessThan(1.0, microtime(true) - $start);
    }

    public function testWaitReturnsWhenTaskSucceedsWithinTimeout()
    {
        Http::fake([
            'http://meilisearch:7700/tasks/7' => Http::sequence()
                ->push(['uid' => 7, 'status' => 'enqueued'])
                ->push(['uid' => 7, 'status' => 'processing'])
                ->push(['uid' => 7, 'status' => 'succeeded']),
        ]);

        $task = MeilisearchTask::fromArray(['taskUid' => 7, 'status' => 'enqueued']);
        $task->wait(5, 10);

        $this->assertTrue($task->isSucceeded());
    }
}
