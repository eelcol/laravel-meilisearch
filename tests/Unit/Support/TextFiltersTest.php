<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\Support\TextFilters;
use Eelcol\LaravelMeilisearch\Tests\Fixtures\Product;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class TextFiltersTest extends TestCase
{
    private function useStrategy(string $strategy, ?int $maxPhraseWords = 10): void
    {
        app()->instance('meilisearch', new MeilisearchConnector([
            'host' => 'http://meilisearch:7700',
            'key' => 123,
            'text_filters' => ['strategy' => $strategy, 'max_phrase_words' => $maxPhraseWords],
        ]));
    }

    public function testTokenize()
    {
        $this->assertSame(['cavus', 'vaste', 'muurbeugel', 'heos', '7', 'zwart'], TextFilters::tokenize('Cavus Vaste Muurbeugel - HEOS 7 Zwart'));
        $this->assertSame(['sony', 'wh', '1000xm5'], TextFilters::tokenize('Sony WH-1000XM5'));
        $this->assertSame(['crème', 'brûlée'], TextFilters::tokenize('Crème Brûlée!'));
    }

    public function testTokenizeWithWordCharacters()
    {
        $this->assertSame(['samsonite', "s'cure", 'spinner'], TextFilters::tokenize("Samsonite S'Cure Spinner", "'-"));
        $this->assertSame(['sony', 'wh-1000xm5'], TextFilters::tokenize('Sony WH-1000XM5', "'-"));
        $this->assertSame(['muurbeugel', 'heos'], TextFilters::tokenize('Muurbeugel - HEOS', "'-"), 'a loose dash is not a word');
        $this->assertSame(["auto's", 'en', 'fietsen'], TextFilters::tokenize("Auto's en fietsen", "'"));
        $this->assertSame(['a', 'b'], TextFilters::tokenize('a/b', '-'), 'other characters still separate words');
        $this->assertSame(['samsonite', 's', 'cure'], TextFilters::tokenize("Samsonite S'Cure"), 'default: split');
    }

    public function testWordCharactersAreUsedForFieldsAndFilters()
    {
        app()->instance('meilisearch', new MeilisearchConnector([
            'host' => 'http://meilisearch:7700',
            'key' => 123,
            'text_filters' => ['strategy' => 'suffixes', 'word_characters' => "'-"],
        ]));

        $document = Meilisearch::withTextFilters(['title' => "S'Cure"], ['title']);
        $this->assertSame(["s'cure"], $document['title__words']);
        $this->assertSame(["s'cure", "'cure", 'cure', 'ure', 're'], $document['title__contains']);

        $this->assertSame(
            ["'title__words' = 's\\'cure spinner'", "'title__contains' STARTS WITH 'wh-1000'"],
            MeilisearchQuery::index('products')
                ->whereHasWords('title', "S'Cure Spinner")
                ->whereContains('title', 'WH-1000')
                ->getSearchFilters()
        );
    }

    public function testPhrases()
    {
        $this->assertSame(
            ['ticket', 'ticket to', 'ticket to ride', 'to', 'to ride', 'ride'],
            TextFilters::phrases(['ticket', 'to', 'ride'], null)
        );
        $this->assertSame(['a', 'a b', 'b', 'b c', 'c'], TextFilters::phrases(['a', 'b', 'c'], 2));
    }

    public function testParts()
    {
        $this->assertSame(['europa', 'uropa', 'ropa', 'opa', 'pa'], TextFilters::parts(['europa'], TextFilters::STRATEGY_SUFFIXES, 2));
        $this->assertSame(['ab', 'abc', 'bc', '7'], TextFilters::parts(['abc', '7'], TextFilters::STRATEGY_SUBSTRINGS, 2));
        $this->assertSame(['abcd', 'bcd'], TextFilters::parts(['abcd'], TextFilters::STRATEGY_SUFFIXES, 3));
    }

    public function testPhrasesToMatchSplitsLongPhrases()
    {
        $this->assertSame(['a b c'], TextFilters::phrasesToMatch(['a', 'b', 'c'], 3));
        $this->assertSame(['a b', 'b c', 'c d'], TextFilters::phrasesToMatch(['a', 'b', 'c', 'd'], 2));
    }

    public function testDeclarationAndStrip()
    {
        $this->assertSame(
            ['title' => ['words', 'contains'], 'brand' => ['contains']],
            TextFilters::normalizeDeclaration(['title', 'brand' => 'contains'])
        );
        $this->assertSame(['title__words', 'title__contains'], TextFilters::fieldNames(['title']));
        $this->assertSame(['id' => 1, 'title' => 'x'], TextFilters::strip(['id' => 1, 'title' => 'x', 'title__words' => [], 'title__contains' => []]));

        $this->expectException(InvalidArgumentException::class);
        TextFilters::normalizeDeclaration(['title' => 'suffix']);
    }

    public function testFiltersWithSuffixStrategy()
    {
        $this->useStrategy('suffixes');

        $filters = MeilisearchQuery::index('products')
            ->whereHasWords('title', 'MacBook Air')
            ->whereDoesntHaveWords('title', 'hoes')
            ->whereContains('title', '1000XM')
            ->whereContains('title', 'prestige pro')
            ->whereDoesntContain('title', "it's")
            ->getSearchFilters();

        $this->assertSame([
            "'title__words' = 'macbook air'",
            "NOT ('title__words' = 'hoes')",
            "'title__contains' STARTS WITH '1000xm'",
            "('title__contains' STARTS WITH 'prestige' AND 'title__contains' STARTS WITH 'pro')",
            "NOT ('title__contains' STARTS WITH 'it' AND 'title__contains' STARTS WITH 's')",
        ], $filters);
    }

    public function testFiltersWithSubstringStrategyAndLongPhrases()
    {
        $this->useStrategy('substrings', 3);

        $filters = MeilisearchQuery::index('products')
            ->whereContains('title', 'melk')
            ->whereHasWords('title', 'one two three four')
            ->getSearchFilters();

        $this->assertSame([
            "'title__contains' = 'melk'",
            "('title__words' = 'one two three' AND 'title__words' = 'two three four')",
        ], $filters);
    }

    public function testModelWithTraitGetsFieldsAutomatically()
    {
        $this->useStrategy('suffixes', null);
        Http::fake(['*' => Http::response(['taskUid' => 1, 'indexUid' => 'products', 'status' => 'enqueued', 'type' => 'x'], 202)]);

        Meilisearch::addDocuments('products', collect([new Product(['id' => 1, 'title' => 'Ticket to Ride'])]));

        Http::assertSent(function (Request $request) {
            $document = $request->data()[0];

            return $document['title__words'] === ['ticket', 'ticket to', 'ticket to ride', 'to', 'to ride', 'ride']
                && $document['title__contains'] === ['ticket', 'icket', 'cket', 'ket', 'et', 'to', 'ride', 'ide', 'de'];
        });
    }

    public function testHelperForArrays()
    {
        $this->useStrategy('suffixes');

        $single = Meilisearch::withTextFilters(['id' => 1, 'title' => 'Mini Max'], ['title' => 'words']);
        $this->assertSame(['mini', 'mini max', 'max'], $single['title__words']);
        $this->assertArrayNotHasKey('title__contains', $single);

        $list = Meilisearch::withTextFilters([['id' => 1, 'title' => 'a'], ['id' => 2, 'price' => 5]], ['title']);
        $this->assertSame(['a'], $list[0]['title__contains']);
        $this->assertArrayNotHasKey('title__words', $list[1], 'documents without the attribute are left alone');
    }

    public function testGeneratedFieldsAreRemovedFromResults()
    {
        $this->useStrategy('suffixes');
        Http::fake(['*' => Http::response(['hits' => [['id' => 1, 'title' => 'x', 'title__words' => ['x'], 'title__contains' => ['x']]]])]);

        $this->assertSame(['id' => 1, 'title' => 'x'], MeilisearchQuery::index('products')->get()->first()->getData());
    }

    public function testAutoStrategyFollowsServerVersion()
    {
        Http::fake(['http://meilisearch:7700/version' => Http::sequence()
            ->push(['pkgVersion' => '1.12.3'])
            ->push(['pkgVersion' => '1.17.0'])]);

        app()->instance('meilisearch', new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
        $this->assertSame(TextFilters::STRATEGY_SUBSTRINGS, Meilisearch::getTextFilterStrategy());
        $this->assertSame(TextFilters::STRATEGY_SUBSTRINGS, Meilisearch::getTextFilterStrategy(), 'the strategy is cached');

        Meilisearch::swap(new MeilisearchConnector(['host' => 'http://meilisearch:7700', 'key' => 123]));
        $this->assertSame(TextFilters::STRATEGY_SUFFIXES, Meilisearch::getTextFilterStrategy());
        Http::assertSentCount(2);
    }
}
