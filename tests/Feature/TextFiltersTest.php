<?php

namespace Eelcol\LaravelMeilisearch\Tests\Feature;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use Eelcol\LaravelMeilisearch\Tests\Fixtures\Product;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Support\Facades\File;

class TextFiltersTest extends TestCase
{
    private const INDEX = 'lm_test_text_filters';

    private const TITLES = [
        1 => 'Apple MacBook Air 13 inch M3',
        2 => 'MacBook Air hoes 13 inch',
        3 => 'Big Green Egg Mini',
        4 => 'Big Green Egg MiniMax',
        5 => 'Apple iPhone 11 Pro',
        6 => 'Apple iPhone 11 screen protector',
        7 => 'Apple iPhone 11',
        8 => 'Sony WH-1000XM5 koptelefoon',
        9 => 'Philips koffiemachine met melkopschuimer',
        10 => 'Philips koffiemachine',
        11 => 'Chanel No 5 Eau de Parfum',
        12 => 'Chanel No 19',
    ];

    private string $configFile;

    public function setUp(): void
    {
        parent::setUp();

        $this->useRealMeilisearch();
        $this->configFile = base_path('database/meilisearch/' . self::INDEX . '.php');

        if (Meilisearch::indexExists(self::INDEX)) {
            Meilisearch::deleteIndex(self::INDEX)->wait(60);
        }
    }

    public function tearDown(): void
    {
        File::delete($this->configFile);

        if (Meilisearch::indexExists(self::INDEX)) {
            Meilisearch::deleteIndex(self::INDEX)->wait(60);
        }

        parent::tearDown();
    }

    private function connector(?string $strategy = null, ?int $maxPhraseWords = 10, string $wordCharacters = ''): MeilisearchConnector
    {
        $connector = new MeilisearchConnector([
            'host' => getenv('MEILISEARCH_TEST_HOST') ?: 'http://meilisearch142:7700',
            'key' => getenv('MEILISEARCH_TEST_KEY') ?: 'test',
            'text_filters' => [
                'strategy' => $strategy ?? 'auto',
                'max_phrase_words' => $maxPhraseWords,
                'word_characters' => $wordCharacters,
            ],
        ]);

        Meilisearch::swap($connector);

        return $connector;
    }

    private function setUpIndexWithCommand(): void
    {
        File::ensureDirectoryExists(dirname($this->configFile));
        File::put($this->configFile, "<?php\n\nreturn " . var_export([
            'primaryKey' => 'id',
            'search' => ['title'],
            'model' => Product::class,
        ], true) . ";\n");

        $this->artisan('meilisearch:set-index-settings')->assertExitCode(0);
        Meilisearch::getTasks(['indexUids' => [self::INDEX], 'limit' => 1])->first()->wait(60);
    }

    private function addProducts(): void
    {
        $products = collect(self::TITLES)->map(fn ($title, $id) => new Product(['id' => $id, 'title' => $title]))->values();
        Meilisearch::addDocuments(self::INDEX, $products)->wait(60);
    }

    private function ids($query): array
    {
        return $query->limit(100)->get()->map(fn ($document) => $document['id'])->sort()->values()->all();
    }

    private function products()
    {
        return MeilisearchQuery::index(self::INDEX);
    }

    private function assertFilters(): void
    {
        // whole words and word sequences
        $this->assertSame([1, 2], $this->ids($this->products()->whereHasWords('title', 'macbook air')));
        $this->assertSame([1], $this->ids($this->products()->whereHasWords('title', 'MacBook Air')->whereDoesntHaveWords('title', 'hoes')));
        $this->assertSame([3], $this->ids($this->products()->whereHasWords('title', 'mini')));
        $this->assertSame([11], $this->ids($this->products()->whereHasWords('title', 'no 5')));
        $this->assertSame([], $this->ids($this->products()->whereHasWords('title', 'air macbook')));

        // "pro" as a word versus as a part of a word
        $this->assertSame([6, 7], $this->ids($this->products()->whereHasWords('title', 'iphone 11')->whereDoesntHaveWords('title', 'pro')));
        $this->assertSame([7], $this->ids($this->products()->whereHasWords('title', 'iphone 11')->whereDoesntContain('title', 'pro')));

        // parts of words
        $this->assertSame([3, 4], $this->ids($this->products()->whereContains('title', 'mini')));
        $this->assertSame([8], $this->ids($this->products()->whereContains('title', '1000xm')));
        $this->assertSame([8], $this->ids($this->products()->whereContains('title', 'telefoon')));
        $this->assertSame([10], $this->ids($this->products()->whereContains('title', 'koffiemachine')->whereDoesntContain('title', 'melk')));
        $this->assertSame([5, 6], $this->ids($this->products()->whereContains('title', 'iphone pro'))); // "protector" contains "pro"

        // combined with a normal filter and inside a closure
        $this->assertSame([5, 6, 7], $this->ids($this->products()->where(function ($q) {
            $q->whereContains('title', 'phone');
        })));
    }

    public function testTextFiltersWithAutomaticStrategy()
    {
        $this->connector();
        $this->setUpIndexWithCommand();
        $this->addProducts();

        $document = Meilisearch::getDocument(self::INDEX, 1);
        $this->assertArrayNotHasKey('title__words', $document->getData(), 'generated fields are hidden');

        $this->assertFilters();
    }

    public function testCommandMakesFieldsFilterableAndIsIdempotent()
    {
        $this->connector();
        $this->setUpIndexWithCommand();

        $filterable = json_encode(Meilisearch::getFilterableAttributes(self::INDEX)->getData());
        $this->assertStringContainsString('title__words', $filterable);
        $this->assertStringContainsString('title__contains', $filterable);

        $this->artisan('meilisearch:set-index-settings')
            ->expectsOutput("Settings of index '" . self::INDEX . "' are up to date")
            ->assertExitCode(0);
    }

    public function testWordCharacters()
    {
        $this->connector(null, 10, "'-");
        $this->setUpIndexWithCommand();
        Meilisearch::addDocuments(self::INDEX, collect([
            new Product(['id' => 1, 'title' => "Samsonite S'Cure Spinner 69cm"]),
            new Product(['id' => 2, 'title' => 'Samsonite Cure Bag']),
            new Product(['id' => 3, 'title' => 'Sony WH-1000XM5']),
        ]))->wait(60);

        $this->assertSame([1], $this->ids($this->products()->whereHasWords('title', "s'cure spinner")));
        $this->assertSame([2], $this->ids($this->products()->whereHasWords('title', 'cure')));
        $this->assertSame([1, 2], $this->ids($this->products()->whereContains('title', 'cure')));
        $this->assertSame([1], $this->ids($this->products()->whereContains('title', "s'c")));
        $this->assertSame([3], $this->ids($this->products()->whereHasWords('title', 'wh-1000xm5')));
        $this->assertSame([], $this->ids($this->products()->whereHasWords('title', '1000xm5')));
        $this->assertSame([3], $this->ids($this->products()->whereContains('title', '1000xm')));
    }

    public function testLongPhrasesAreSplit()
    {
        $this->connector(null, 2);
        $this->setUpIndexWithCommand();
        $this->addProducts();

        $this->assertSame([4], $this->ids($this->products()->whereHasWords('title', 'big green egg minimax')));
        $this->assertSame([1, 2, 3, 5, 6, 7, 8, 9, 10, 11, 12], $this->ids($this->products()->whereDoesntHaveWords('title', 'big green egg minimax')));
    }

    public function testDataWrittenOnOldVersionWorksAfterUpgrade()
    {
        $this->requiresMeilisearch('1.17');

        // written with the strategy of Meilisearch < 1.17 ...
        $this->connector(TextFilters::STRATEGY_SUBSTRINGS);
        $this->setUpIndexWithCommand();
        $this->addProducts();

        // ... and filtered with the strategy of Meilisearch 1.17+
        $this->connector(TextFilters::STRATEGY_SUFFIXES);
        $this->assertFilters();
    }
}
