<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class SettingsTest extends TestCase
{
    private const INDEX = 'lm_test_settings';

    /**
     * Minimum Meilisearch version per setting.
     */
    private const SINCE = [
        'separatorTokens' => '1.4',
        'nonSeparatorTokens' => '1.4',
        'dictionary' => '1.4',
        'proximityPrecision' => '1.6',
        'searchCutoffMs' => '1.8',
        'localizedAttributes' => '1.10',
        'facetSearch' => '1.12',
        'prefixSearch' => '1.12',
        'embedders' => '1.13',
        'wordPosition' => '1.58',
    ];

    public function setUp(): void
    {
        parent::setUp();

        $this->useRealMeilisearch();

        if (Meilisearch::indexExists(self::INDEX)) {
            Meilisearch::deleteIndex(self::INDEX)->wait(60);
        }

        Meilisearch::createIndex(self::INDEX, 'id')->wait(60);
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

    public function testEverySupportedSettingCanBeRead()
    {
        foreach (MeilisearchConnector::availableSettings() as $setting => $route) {
            if (isset(self::SINCE[$setting]) && !$this->serverSupports(self::SINCE[$setting])) {
                continue;
            }

            $value = Meilisearch::getSetting(self::INDEX, $setting);

            $this->assertEquals(
                Meilisearch::getSettings(self::INDEX)[$setting] ?? null,
                $value,
                "Setting {$setting} differs between /settings and /settings/{$route}"
            );
        }
    }

    public function testSyncSettingsIsIdempotent()
    {
        $settings = [
            'searchableAttributes' => ['title', 'brand', 'description'],
            'filterableAttributes' => ['brand', 'color', 'price'],
            'sortableAttributes' => ['price'],
            'displayedAttributes' => ['id', 'title', 'brand', 'price'],
            'rankingRules' => ['sort', 'words', 'typo', 'proximity', 'attribute', 'exactness'],
            'stopWords' => ['the', 'a'],
            'synonyms' => ['phone' => ['smartphone', 'mobile'], 'tv' => ['television']],
            'distinctAttribute' => 'brand',
            'typoTolerance' => ['minWordSizeForTypos' => ['oneTypo' => 4, 'twoTypos' => 10], 'disableOnAttributes' => ['brand']],
            'pagination' => ['maxTotalHits' => 5000],
            'faceting' => ['maxValuesPerFacet' => 250],
        ];

        if ($this->serverSupports('1.4')) {
            $settings['separatorTokens'] = ['|'];
            $settings['dictionary'] = ['J. R. R.'];
        }

        if ($this->serverSupports('1.6')) {
            $settings['proximityPrecision'] = 'byAttribute';
        }

        if ($this->serverSupports('1.8')) {
            $settings['searchCutoffMs'] = 300;
        }

        if ($this->serverSupports('1.10')) {
            $settings['localizedAttributes'] = [['attributePatterns' => ['title_nl'], 'locales' => ['nld']]];
        }

        if ($this->serverSupports('1.12')) {
            $settings['facetSearch'] = false;
            $settings['prefixSearch'] = 'disabled';
        }

        if ($this->serverSupports('1.14')) {
            $settings['filterableAttributes'][] = [
                'attributePatterns' => ['category_*'],
                'features' => ['facetSearch' => true, 'filter' => ['equality' => true, 'comparison' => false]],
            ];
        }

        $task = Meilisearch::syncSettings(self::INDEX, $settings);
        $this->assertNotNull($task);
        $task->wait(60);

        $this->assertNull(
            Meilisearch::syncSettings(self::INDEX, $settings),
            'A second sync with the same settings should not send an update'
        );

        $this->assertSame(['title', 'brand', 'description'], Meilisearch::getSearchableAttributes(self::INDEX)->getData());
        $this->assertSame('brand', Meilisearch::getDistinctAttribute(self::INDEX));
    }

    public function testObjectSettingsAreUpdatedPartially()
    {
        Meilisearch::updateFaceting(self::INDEX, ['maxValuesPerFacet' => 42])->wait(60);
        Meilisearch::updateTypoTolerance(self::INDEX, ['disableOnWords' => ['skype']])->wait(60);
        Meilisearch::updateTypoTolerance(self::INDEX, ['enabled' => true])->wait(60);

        $this->assertSame(42, Meilisearch::getFaceting(self::INDEX)['maxValuesPerFacet']);
        $this->assertSame(['skype'], Meilisearch::getTypoTolerance(self::INDEX)['disableOnWords']);

        Meilisearch::resetFaceting(self::INDEX)->wait(60);
        $this->assertSame(100, Meilisearch::getFaceting(self::INDEX)['maxValuesPerFacet']);
    }

    public function testFilterValuesWithQuotesAndBackslashes()
    {
        Meilisearch::updateFilterableAttributes(self::INDEX, ['brand', 'path'])->wait(60);
        Meilisearch::addDocuments(self::INDEX, [
            ['id' => 1, 'brand' => "O'Neill", 'path' => 'C:\\temp'],
            ['id' => 2, 'brand' => 'Nike', 'path' => 'C:\\other'],
        ])->wait(60);

        $this->assertSame([1], MeilisearchQuery::index(self::INDEX)->where('brand', '=', "O'Neill")->get()->pluck('id')->all());
        $this->assertSame([1], MeilisearchQuery::index(self::INDEX)->whereIn('brand', ["O'Neill", 'Adidas'])->get()->pluck('id')->all());

        if ($this->serverSupports('1.4')) {
            $this->assertSame([1], MeilisearchQuery::index(self::INDEX)->where('path', '=', 'C:\\temp')->get()->pluck('id')->all());
        }
    }

    public function testInvalidSettingThrowsApiException()
    {
        try {
            Meilisearch::updateSettings(self::INDEX, ['rankingRules' => ['not-a-rule']]);
            $this->fail('Expected MeilisearchApiException');
        } catch (MeilisearchApiException $e) {
            $this->assertSame(400, $e->getHttpStatus());
            $this->assertNotEmpty($e->getErrorCode());
        }
    }
}
