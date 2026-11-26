<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Support\SettingsComparator;
use Eelcol\LaravelMeilisearch\Exceptions\DocumentNotFound;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchException;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class SettingsAndErrorsTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
    }

    private function task(): array
    {
        return ['taskUid' => 1, 'indexUid' => 'products', 'status' => 'enqueued', 'type' => 'settingsUpdate'];
    }

    public function testFilterValuesAreEscaped()
    {
        $filters = MeilisearchQuery::index('products')
            ->where('brand', '=', "O'Neill")
            ->where('path', '=', 'C:\\temp')
            ->whereIn('tag', ["it's", 'a\\b'])
            ->getSearchFilters();

        $this->assertSame([
            "'brand' = 'O\\'Neill'",
            "'path' = 'C:\\\\temp'",
            "'tag' IN ['it\\'s','a\\\\b']",
        ], $filters);
    }

    public function testMagicSettingMethods()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/products/settings/search-cutoff-ms' => Http::response('150'),
            'http://meilisearch:7700/indexes/products/settings/distinct-attribute' => Http::response('null'),
            'http://meilisearch:7700/indexes/products/settings/synonyms' => Http::response($this->task(), 202),
            'http://meilisearch:7700/indexes/products/settings' => Http::response($this->task(), 202),
            '*' => Http::response([], 500),
        ]);

        $this->assertSame(150, Meilisearch::getSearchCutoffMs('products'));
        $this->assertNull(Meilisearch::getDistinctAttribute('products'));

        Meilisearch::updateSynonyms('products', ['phone' => ['smartphone']]);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->url() === 'http://meilisearch:7700/indexes/products/settings'
            && $request->data() === ['synonyms' => ['phone' => ['smartphone']]]);

        Meilisearch::updateSearchCutoffMs('products', 200);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->data() === ['searchCutoffMs' => 200]);

        Meilisearch::resetSynonyms('products');
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'http://meilisearch:7700/indexes/products/settings/synonyms');
    }

    public function testUnknownSettingThrows()
    {
        $this->expectException(InvalidArgumentException::class);
        Meilisearch::updateSetting('products', 'synonym', []);
    }

    public function testUnknownMethodStillThrows()
    {
        $this->expectException(\BadMethodCallException::class);
        Meilisearch::doesNotExist('products');
    }

    public function testSyncSettingsOnlySendsChangedSettings()
    {
        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'searchableAttributes' => ['title', 'brand'],
                    'filterableAttributes' => ['brand', 'color'],
                    'synonyms' => ['phone' => ['smartphone', 'mobile']],
                    'typoTolerance' => ['enabled' => true, 'minWordSizeForTypos' => ['oneTypo' => 5, 'twoTypos' => 9]],
                    'embedders' => ['default' => ['source' => 'openAi', 'apiKey' => 'sk-XXX...', 'model' => 'text-embedding-3-small']],
                    'stopWords' => [],
                ]);
            }

            return Http::response(['taskUid' => 2, 'indexUid' => 'products', 'status' => 'enqueued', 'type' => 'settingsUpdate'], 202);
        });

        $task = Meilisearch::syncSettings('products', [
            'searchableAttributes' => ['brand', 'title'],                              // order changed
            'filterableAttributes' => ['color', 'brand'],                              // same set
            'synonyms' => ['phone' => ['mobile', 'smartphone']],                       // same
            'typoTolerance' => ['minWordSizeForTypos' => ['oneTypo' => 5]],            // same subset
            'embedders' => ['default' => ['source' => 'openAi', 'apiKey' => 'sk-real']], // api key ignored
            'stopWords' => ['the'],                                                    // changed
        ]);

        $this->assertNotNull($task);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && $request->data() === ['searchableAttributes' => ['brand', 'title'], 'stopWords' => ['the']]);
    }

    public function testSettingsComparator()
    {
        $this->assertFalse(SettingsComparator::differs('filterableAttributes',
            [['attributePatterns' => ['genre'], 'features' => ['facetSearch' => true]], 'brand'],
            ['brand', ['features' => ['facetSearch' => true], 'attributePatterns' => ['genre']]]
        ));
        $this->assertTrue(SettingsComparator::differs('rankingRules', ['words', 'typo'], ['typo', 'words']));
        $this->assertFalse(SettingsComparator::differs('distinctAttribute', 'brand', 'brand'));
        $this->assertTrue(SettingsComparator::differs('distinctAttribute', null, null));
        $this->assertTrue(SettingsComparator::differs('faceting', ['maxValuesPerFacet' => 10], ['maxValuesPerFacet' => 100]));
    }

    public function testApiErrorsThrowExceptions()
    {
        Http::fake([
            'http://meilisearch:7700/indexes/products/documents/5' => Http::response([
                'message' => 'Document `5` not found.',
                'code' => 'document_not_found',
                'type' => 'invalid_request',
                'link' => 'https://docs.meilisearch.com/errors#document_not_found',
            ], 404),
            'http://meilisearch:7700/indexes/products/settings' => Http::response([
                'message' => 'Unknown field `synonym`',
                'code' => 'bad_request',
                'type' => 'invalid_request',
                'link' => 'https://docs.meilisearch.com/errors#bad_request',
            ], 400),
        ]);

        try {
            Meilisearch::getDocument('products', 5);
            $this->fail('Expected DocumentNotFound');
        } catch (DocumentNotFound $e) {
            $this->assertSame('document_not_found', $e->getErrorCode());
            $this->assertSame(404, $e->getHttpStatus());
        }

        try {
            Meilisearch::updateSettings('products', ['synonym' => []]);
            $this->fail('Expected MeilisearchApiException');
        } catch (MeilisearchApiException $e) {
            $this->assertInstanceOf(MeilisearchException::class, $e);
            $this->assertSame('bad_request', $e->getErrorCode());
            $this->assertSame('Unknown field `synonym`', $e->getMessage());
        }
    }
}
