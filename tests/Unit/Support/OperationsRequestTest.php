<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class OperationsRequestTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));

        Http::fake(['*' => Http::response(['taskUid' => 1, 'indexUid' => null, 'status' => 'enqueued', 'type' => 'x'], 202)]);
    }

    public function testDocumentOptionsBecomeQueryParameters()
    {
        Meilisearch::addDocuments('products', [['id' => 1]], ['primaryKey' => 'id', 'skipCreation' => true, 'customMetadata' => 'import 1']);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'http://meilisearch:7700/indexes/products/documents?primaryKey=id&skipCreation=true&customMetadata=import+1'
            && $request->data() === [['id' => 1]]);
    }

    public function testTaskFiltersAreCommaSeparated()
    {
        Meilisearch::cancelTasks(['statuses' => ['enqueued', 'processing'], 'indexUids' => ['products']]);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://meilisearch:7700/tasks/cancel?statuses=enqueued%2Cprocessing&indexUids=products');
    }

    public function testExportAndSwapWithRename()
    {
        Meilisearch::export('https://other:7700', ['apiKey' => 'secret', 'indexes' => ['products*' => ['overrideSettings' => true]]]);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://meilisearch:7700/export'
            && $request->data() === ['url' => 'https://other:7700', 'apiKey' => 'secret', 'indexes' => ['products*' => ['overrideSettings' => true]]]);

        Meilisearch::swapIndex('products_new', 'products', rename: true);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://meilisearch:7700/swap-indexes'
            && $request->data() === [['indexes' => ['products_new', 'products'], 'rename' => true]]);
    }
}
