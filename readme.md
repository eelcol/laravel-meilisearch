# Laravel Meilisearch with QueryBuilder
When you want to use Meilisearch in your Laravel application, you can use Laravel Scout. This is an easy way to sync your models to Meilisearch and quickly search models using Meilisearch. However, sometimes Laravel Scout is not enough. For example if you want:

- More control over your Meilisearch database: do not only save models for example.
- Set searchable, filterable or sortable attributes.
- Perform more complex queries to Meilisearch, for example with multiple filters.
- Use a query builder to fetch data from the Meilisearch database.
- To use some functionalities that are not available in Meilisearch out-of-the-box. For example, displaying documents in random order or displaying facets that are not available in the filtered documents.

This package deals with these kind of situations. You decide which information to send to Meilisearch, and which information you want back. The query builder specifically built for Meilisearch helps to build more complex queries.

When using this package, you should determine yourself when and which data you sent to Meilisearch. So if you automatically want to sent models to Meilisearch after a model is saved or created, Laravel Scout might be a better solution.

## Compatibility
Since version 3.0, this package follows [semantic versioning](https://semver.org) and is no longer tied to a single Meilisearch version. One version of the package supports every Meilisearch version from 1.3 onwards. Features that need a newer Meilisearch version are listed in the table [Features per Meilisearch version](#features-per-meilisearch-version).

| Package version | Meilisearch             | PHP  | Laravel |
|-----------------|-------------------------|------|---------|
| ^3.0            | 1.3 and newer (tested up to 1.58) | 8.2+ | 8 – 13  |
| ~2.3.0          | 1.3                     | 8.1+ | 8 – 13  |
| ~2.2.0          | 1.2                     | 8.1+ |         |
| ~2.1.0          | 1.1                     | 8.1+ |         |
| ~2.0.0          | 0.30 and 1.0            | 8.1+ |         |
| ^1.0            | 0.28                    |      |         |
| <=1             | up to 0.27              |      |         |

Every release of 3.x is tested against the Meilisearch versions listed in [docker/meilisearch-versions.txt](docker/meilisearch-versions.txt), see [Testing](#testing).

## Installation

```
composer require eelcol/laravel-meilisearch:^3.0
```

Upgrading from 2.x? Read [Upgrading from 2.x to 3.0](#upgrading-from-2x-to-30).

### Setup .env
Change your .env to include the following variables:
```
MEILISEARCH_HOST=...
MEILISEARCH_KEY=...
```
When not using a Meilisearch key, the .env variable MEILISEARCH_KEY can be any value.

Optionally, change how long the package waits for Meilisearch, in seconds:
```
MEILISEARCH_TIMEOUT=30           # waiting for an answer (default 30)
MEILISEARCH_CONNECT_TIMEOUT=10   # waiting for a connection (default 10)
```

### Publish assets

```
php artisan vendor:publish --tag=laravel-meilisearch
```

## Getting started
### Create an index
First you need to create an index to save documents to. For example, you need an index to save our products catalogue to. So the following command can be used:

```
php artisan meilisearch:create-index products
```

This command will create a file `database/meilisearch/products.php`. In this file, you can adjust settings for this index. This is not required, however it is highly recommended. If you leave the standard settings, Meilisearch will use all columns of your data to search on. To achieve this, Meilisearch must index all columns of your data. This will take a longer time, and uses more server resources. That's why it is recommended to specify which columns should be searchable, filterable and sortable.

Everytime you want to change something to the settings, simply change this file. After the changes, run the command below.

### Migrate the index to the Meilisearch database
Now the index has to be actually created. To achieve this, run the following command:

```
php artisan meilisearch:set-index-settings
```

Compare this to the database migrations of Laravel. First you have to create a database migration, next you have to run the migration to actually create the table, or make the adjustment.

Run this command *every time you make changes to the `database/meilisearch/products.php` file*. Also, run this command *on every deployment*, so you have an up-to-date Meilisearch instance in production.

When you want to set the index settings on a different Meilisearch installation, you can use the `--mshost` and `--mskey` options:

```
php artisan meilisearch:set-index-settings --mshost=http://another-meilisearch-installation:7700 --mskey=secret-key
```

The command compares the settings in the file with the current settings in Meilisearch and only sends the settings that changed, in a single task. Running it when nothing changed does not trigger any reindexing.

### Index settings
Besides `search`, `filters`, `sortable`, `ranking`, `max_total_hits` and `max_values_per_facet`, every [Meilisearch index setting](https://www.meilisearch.com/docs/reference/api/settings) can be set in `database/meilisearch/{index}.php` under the `settings` key, using the names from the Meilisearch documentation:

```php
'settings' => [
    'synonyms' => ['phone' => ['smartphone', 'mobile']],
    'stopWords' => ['the', 'a'],
    'distinctAttribute' => 'product_group_id',
    'typoTolerance' => ['minWordSizeForTypos' => ['oneTypo' => 4, 'twoTypos' => 8]],
    'faceting' => ['sortFacetValuesBy' => ['*' => 'count']],
    'localizedAttributes' => [['attributePatterns' => ['title_nl'], 'locales' => ['nld']]],
],
```

Settings can also be managed in code. Every setting has a `get`, `update` and `reset` method:

```php
Meilisearch::getSynonyms('products');
Meilisearch::updateSynonyms('products', ['phone' => ['smartphone']]);
Meilisearch::resetSynonyms('products');

// the same, using the setting name
Meilisearch::getSetting('products', 'synonyms');
Meilisearch::updateSetting('products', 'synonyms', ['phone' => ['smartphone']]);
Meilisearch::resetSetting('products', 'synonyms');

// all settings at once
Meilisearch::getSettings('products');
Meilisearch::updateSettings('products', ['stopWords' => ['the'], 'searchCutoffMs' => 150]);
Meilisearch::resetSettings('products');

// only update what differs from the current settings, returns null when nothing changed
Meilisearch::syncSettings('products', ['stopWords' => ['the'], 'searchCutoffMs' => 150]);
```

Available settings: `displayedAttributes`, `searchableAttributes`, `filterableAttributes`, `sortableAttributes`, `rankingRules`, `stopWords`, `synonyms`, `distinctAttribute`, `typoTolerance`, `faceting`, `pagination`, `separatorTokens`, `nonSeparatorTokens`, `dictionary`, `proximityPrecision`, `searchCutoffMs`, `localizedAttributes`, `facetSearch`, `prefixSearch`, `embedders` and `wordPosition`. Some of them need a recent Meilisearch version, see [Features per Meilisearch version](#features-per-meilisearch-version).

Object settings (`typoTolerance`, `faceting`, `pagination`, `embedders` and `wordPosition`) are updated partially: keys you leave out keep their current value.

When syncing, the order of `searchableAttributes`, `rankingRules` and `localizedAttributes` matters, because it determines relevancy. The order of filterable, sortable and displayed attributes, stop words, tokens and dictionary words does not. API keys of embedders are not compared, because Meilisearch only returns them masked: use `updateEmbedders` to change an API key.

Since Meilisearch 1.14, filterable attributes can also be configured per pattern:

```php
'filters' => [
    'brand',
    ['attributePatterns' => ['category_*'], 'features' => ['facetSearch' => true, 'filter' => ['equality' => true, 'comparison' => false]]],
],
```

## Master data in Meilisearch
All the functionalities that are mentioned in the Meilisearch docs are available in this package. The most important functionalities are listed below:

### Insert data
To insert a document in the index `products`, you can do 1 of the following:
```php
Meilisearch::addDocument('products', [
    'id' => 1,
    'title' => 'iPhone SE'
]);
```
```php
Meilisearch::addDocuments('products', [
    [
        'id' => 1,
        'title' => 'iPhone SE'
    ],
    [
        'id' => 2,
        'title' => 'Samsung Galaxy'
    ]
]);
```

You can also directly insert a model or collection. A model gets converted to an array. In order to do this, the package check if the following methods exists on the object, in the following order:
```php
- toMeilisearch()
- toSearchableArray()
- toArray()
```

A `Product` model for example, can look like the following:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function toMeilisearch(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => Str::slug($this->title),
        ];
    }
}
```

The model can be inserted like this:
```php
$product = App\Models\Product::find(1);
Meilisearch::addDocument('products', $product);

// the product will be inserted like:
// [
//      'id' => 1,
//      'title' => 'iPhone SE',
//      'slug' => 'iphone-se'
// ]
```

A collection can also be directly inserted:
```php
$products = App\Models\Product::all();
Meilisearch::addDocuments('products', $products);
```

`addDocuments` replaces existing documents with the same id completely. `updateDocuments` only changes the attributes you send, the other attributes keep their value:

```php
Meilisearch::updateDocuments('products', [['id' => 1, 'price' => 899]]);
Meilisearch::updateDocument('products', ['id' => 1, 'price' => 899]);
```

Both methods accept options:

```php
Meilisearch::addDocuments('products', $products, [
    'primaryKey' => 'sku',             // when the index has no primary key yet
    'customMetadata' => 'import-42',   // stored on the task (Meilisearch 1.26+)
    'skipCreation' => true,            // only update existing documents (Meilisearch 1.31+)
]);
```

### Retrieve data
Documents of an index can be retrieved using the `getDocuments` method. When you want to apply filters, using the query builder is advised. The data is automaticly paginated.

```php
$documents = Meilisearch::getDocuments('products');

$documents = Meilisearch::getDocuments('products', [
    'fields' => ['id', 'title'],
    'filter' => "brand = 'Nike'",
    'ids' => [1, 2, 3],        // Meilisearch 1.14+
    'sort' => ['price:asc'],   // Meilisearch 1.16+
    'limit' => 100,
]);

$document = Meilisearch::getDocument('products', 1);  // throws DocumentNotFound for an unknown id
```

### Delete documents
Documents can be deleted by ID using the `deleteDocument` or `deleteDocuments` methods. These methods return a `MeilisearchTask` object.

```php
$task = Meilisearch::deleteDocument(index: 'products', id: 1);
$task = Meilisearch::deleteDocuments(index: 'products', ids: [1,2,3]);
$task = Meilisearch::deleteAllDocuments('products');  // the index and its settings are kept
```

Documents can also be deleted using the query builder, see below.

### Retrieve facet values
You can retrieve all available values for a given facet. For example, the code below will search for all brands with the letter 'a' in it.

```php
$collection = Meilisearch::searchFacetValues(index: 'products', facetName: 'brand', facetQuery: 'a');

// with other facet search options, like a filter or exact counts (Meilisearch 1.14+)
$collection = Meilisearch::searchFacetValues('products', 'brand', 'a', [
    'filter' => "color = 'red'",
    'exhaustiveFacetCount' => true,
]);
```

The query builder can do the same for the documents that match a query. The search query and filters of the query are applied:

```php
MeilisearchQuery::index('products')
    ->search('shoe')
    ->where('color', '=', 'red')
    ->facetValues('brand', 'a');
```

### Use the query builder
If you want to apply filtering or sorting, I recommend using the query builder. You can take a look in the tests folder to see some examples. A few simple examples are listed below.

#### Filter on attribute
Simple filtering can be done using the `where` method:
```php
$documents = MeilisearchQuery::index('products')
    ->where('title', '=', 'iPhone SE')
    ->get();

$documents = MeilisearchQuery::index('products')
    ->where('price', '<', 100)
    ->get();
```

Multiple `wheres` can also be combined:
```php
$documents = MeilisearchQuery::index('products')
    ->where('title', '=', 'iPhone SE')
    ->where('price', '<', 100)
    ->get();
```

#### Filter with 'or'
Currently, it is not possible to filter with 'OR' on the top-level. If you want to filter with 'OR', you have to create a 'where-group' first. The following call will generate an error:
```php
$documents = MeilisearchQuery::index('products')
    ->where('title', '=', 'iPhone SE')
    ->orWhere('title', '=', 'Samsung Galaxy')
    ->get();
```

The following code will work however:
```php
$documents = MeilisearchQuery::index('products')
    ->where(function ($q) {
        $q->where('title', '=', 'iPhone SE');
        $q->orWhere('title', '=', 'Samsung Galaxy');
    })
    ->get();
```

This is because of the way Meilisearch filters work, and how this package renders the filters. It also prevents possible issues when combining 'AND' and 'OR' statements. For example, the following query could return unexpected results:

```php
$documents = MeilisearchQuery::index('products')
    ->where('title', '=', 'iPhone SE')
    ->orWhere('title', '=', 'Samsung Galaxy')
    ->where('price', '<', 100)
    ->get();
```

Should this query be:
```sql
- (title = 'iPhone SE' OR title = 'Samsung Galaxy') AND price < 100
- title = 'iPhone SE' OR (title = 'Samsung Galaxy' AND price < 100)
- etc...
```

So for now, when using an 'OR' statement, you should start a `where`-group first.

#### Where in
This works best with arrays. For example, you have a product with multiple categories:
```php
[
    'id' => 1,
    'title' => 'iPhone SE',
    'categories' => [
        'phones',
        'smartphones',
        'iphones'
    ],
    'id' => 2,
    'title' => 'Samsung Galaxy',
    'categories' => [
        'phones',
        'smartphones',
        'samsung'
    ],
]
```
This data can be queried:
```php
MeilisearchQuery::index('products')
    ->whereIn('categories', ['phones', 'iphones'])
    ->get();
```

The `whereIn` method will check if *at least 1 of the values* is present on the model. So the query above, will return *all* documents.

#### Where matches
The `whereIn` method will check if at least 1 of the values is present on the model. The `whereMatches` method will check if *ALL* values are present on the model:

```php
// this query will return both iPhone SE and Samsung Galaxy
MeilisearchQuery::index('products')
    ->whereMatches('categories', ['phones', 'smartphones'])
    ->get();

// this query will return ONLY the iPhone SE
MeilisearchQuery::index('products')
    ->whereMatches('categories', ['phones', 'iphone'])
    ->get();

// this query will return ONLY the Samsung Galaxy
MeilisearchQuery::index('products')
    ->whereMatches('categories', ['phones', 'samsung'])
    ->get();
```

#### Empty data
`whereIsEmpty` or `whereNotEmpty` can be used to select documents that have empty values for the given attribute. This matches the following JSON values: `"", [], {}`.

`whereNull` or `whereNotNull` can be used to select documents that have `NULL` values for the given attribute.

```php
MeilisearchQuery::index('products')
    ->whereEmpty('brand')
    ->get();

MeilisearchQuery::index('products')
    ->whereNull('brand')
    ->get();
```

### Using facets
Columns that are attributed as `filterable` can be used in facets. The querybuilder will return these facets with a product-count attached to it. The facets can be defined by using the `setFacets` or `addFacet` methods:

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->setFacets([
        'color',
        'brand'
    ])
    ->get();

MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->addFacet('color')
    ->addFacet('brand')
    ->get();
```

### Delete documents using the querybuilder

You can use filters on a query to delete documents. Other elements on the query, such as pagination or sorting will *not* be applied.

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->delete();
```

The query above will delete all products with the category `phones`.

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->orderBy('title')
    ->limit(20)
    ->delete();
```

The query above is exactly the same as the other query! Remember: when deleting documents using the query builder, only filters will be applied. Limits, ordering and other manipulations will not be applied.

### Specify which attributes to search on
You can specify per query the attributes to search on. By default, a query searches on all attributes you have specified in the settings file. But if you want to search on another set of attributes, you can use the `searchOnAttributes` method. The attributes must be a subset of the attributes you are searching on by default.

For example, when you have setup an index that searches on `title, description and brand` by default, you can make a query that only searches on the title:

```php
MeilisearchQuery::index('products')
    ->search("Nike")
    ->searchOnAttributes(['title'])
    ->get();
```

This query only finds products with `Nike` in the title. If a product does not have `Nike` in the title, but in the `description`, the above query will *not* return this product.

### More filters
Next to `where`, `whereIn`, `whereNotIn`, `whereMatches`, `whereIsEmpty`, `whereNotEmpty`, `whereNull` and `whereNotNull`, these filters are available:

```php
MeilisearchQuery::index('products')
    ->whereBetween('price', [10, 100])           // 'price' 10 TO 100, inclusive
    ->whereExists('discount')                    // the attribute is present
    ->whereNotExists('discount')
    ->whereStartsWith('sku', 'NK-')              // Meilisearch 1.17+
    ->whereNotStartsWith('sku', 'NK-')           // Meilisearch 1.17+
    ->whereRaw("stock > 0 AND warehouse = 'A'")  // any filter expression, not escaped
    ->get();
```

Comparisons (`<`, `>`, `whereBetween`, ...) on strings, like dates in the format `2024-06-01`, work since Meilisearch 1.15.

Values are escaped automatically, so `where('brand', '=', "O'Neill")` works. `whereRaw` is added as is.

### Text filters: whole words and parts of words
Meilisearch filters compare complete values: `where('title', '=', 'MacBook')` only matches a title that is exactly "MacBook". Text filters make it possible to filter on the words *in* an attribute, like `LIKE '%...%'` in SQL, and especially to leave out documents that contain certain words:

```php
MeilisearchQuery::index('products')
    ->whereHasWords('title', 'macbook air')     // contains the words "macbook air", next to each other
    ->whereDoesntHaveWords('title', 'hoes')     // but not the word "hoes"
    ->get();

MeilisearchQuery::index('products')
    ->whereContains('title', 'koffiemachine')   // a word contains "koffiemachine"
    ->whereDoesntContain('title', 'melk')       // no word contains "melk", so also no "melkopschuimer"
    ->get();
```

| Method | Matches | Example |
|--------|---------|---------|
| `whereHasWords($attribute, $words)` | Whole words, in this order and next to each other. | `'mini'` matches "Big Green Egg Mini", not "Big Green Egg MiniMax". `'no 5'` matches "Chanel No 5". |
| `whereDoesntHaveWords($attribute, $words)` | Leaves out documents with these whole words next to each other. | `'pro'` leaves out "iPhone 11 Pro", not "iPhone 11 screen protector". |
| `whereContains($attribute, $text)` | A word contains the text. With several words, every word must be found somewhere, in any order. | `'1000xm'` matches "Sony WH-1000XM5". `'prestige pro'` means "prestige" and "pro". |
| `whereDoesntContain($attribute, $text)` | Leaves out documents where a word contains the text. With several words, documents that contain all of them are left out. | `'pro'` leaves out "iPhone 11 Pro" and "iPhone 11 screen protector". |

Uppercase and lowercase are ignored. By default, everything that is not a letter or a number separates words, so "WH-1000XM5" consists of the words "wh" and "1000xm5". This can be changed, see [Words and punctuation](#words-and-punctuation). These text filters can be combined with all other filters, also inside closures. To filter on the start of the complete value, use `whereStartsWith('title', 'Apple iPhone 11')` (Meilisearch 1.17+).

#### How it works
Meilisearch cannot do this by itself, so the package stores extra fields with every document and filters on those:

- `title__words`: every sequence of consecutive words in the title: "ticket", "ticket to", "ticket to ride", "to", "to ride", "ride".
- `title__contains`: the parts of every word, see [Meilisearch versions](#text-filters-and-meilisearch-versions).

These fields are only filterable: they do not influence search results and relevancy. They are removed from search results and `getDocument(s)`, so you will not see them in your application.

#### Setup with an Eloquent model
Add the `HasMeilisearchTextFilters` trait to the Eloquent model you send to Meilisearch, and declare the attributes:

```php
use Eelcol\LaravelMeilisearch\Concerns\HasMeilisearchTextFilters;

class Product extends Model
{
    use HasMeilisearchTextFilters;

    protected array $meilisearchTextFilters = [
        'title' => ['words', 'contains'],   // both types
        'brand' => 'contains',              // or only one
    ];
}
```

Every time the model is sent with `addDocument(s)` or `updateDocument(s)`, the fields are generated from the data the model sends to Meilisearch (`toMeilisearch()`, `toSearchableArray()` or `toArray()`), so the attributes must be part of that data. This works for every index the model is sent to, also for a copy like `products_new`.

Then point the index config to the model, so `meilisearch:set-index-settings` makes the fields filterable:

```php
// database/meilisearch/products.php
'model' => App\Models\Product::class,
'search' => ['title', 'description'],
```

`'model'` must be the **Eloquent model** with the trait, the class whose data is sent to Meilisearch. It is not a class that you use with `castAs()` to receive search results.

List the searchable attributes in `'search'`. With the default (all attributes), the generated fields would also be searched, which affects relevancy. The command warns about this.

#### Setup with arrays
When you send arrays instead of models, add the fields with `withTextFilters()`. It accepts one document or a list of documents:

```php
$documents = Meilisearch::withTextFilters($documents, ['title' => ['words', 'contains']]);

Meilisearch::addDocuments('products', $documents);
Meilisearch::updateDocuments('products', Meilisearch::withTextFilters($changes, ['title']));  // ['title'] means both types
```

Documents without the attribute are left alone, so a partial update without `title` keeps the stored fields. Declare the same attributes in the index config instead of `'model'`:

```php
// database/meilisearch/products.php
'text_filters' => ['title' => ['words', 'contains']],
```

#### Text filters and Meilisearch versions
Text filters work with every supported Meilisearch version. Only the way parts of words are stored differs:

| Meilisearch | Stored in `title__contains` | `whereContains` filters with | Values for "europa" |
|-------------|-----------------------------|------------------------------|---------------------|
| 1.17 and newer | The suffixes of every word | `STARTS WITH` | europa, uropa, ropa, opa, pa |
| Older than 1.17 | Every part of every word | `=` | eu, eur, euro, europ, europa, ur, uro, ... pa |

Since Meilisearch 1.17, a filter like `title__contains STARTS WITH 'rop'` finds "europa" through the suffix "ropa", which needs far fewer values: about one value per letter instead of one value per combination of letters. The package detects the version automatically. Data written for an older version keeps working after upgrading Meilisearch, because every part of a word also starts with the text that is searched for. To use the more compact storage after upgrading, send the documents again.

The other way around does not work: documents written for Meilisearch 1.17+ and moved to an older version (with a dump or export) cannot be found with `whereContains`. Should you ever need that, set `'strategy' => 'substrings'`, which works on every version, and send the documents again.

#### Options
In `config/meilisearch.php`:

```php
'text_filters' => [
    'strategy' => 'auto',          // 'suffixes' (1.17+), 'substrings' (all versions), or 'auto'
    'max_phrase_words' => 10,      // maximum words in a stored sequence, null for no maximum
    'min_length' => 2,             // minimum length of a part of a word
    'word_characters' => '',       // characters that are part of a word, see below
],
```

- `max_phrase_words` limits the number of values for long titles: a title of 20 words has 210 sequences without a maximum, 155 with a maximum of 10. Longer phrases in `whereHasWords()` still work: they are split into overlapping sequences that must all be present.
- `min_length`: parts of words shorter than this are not stored. Words that are shorter are stored as a whole.
- `word_characters`: see [Words and punctuation](#words-and-punctuation).
- After changing these options, send all documents to Meilisearch again.

#### Words and punctuation
By default, every character that is not a letter or a number separates words, just like Meilisearch does when searching. With `word_characters`, you choose characters that are part of a word instead. For example `"'-"` keeps apostrophes and dashes inside words. A word always contains at least one letter or number, so a loose dash like in "Wall mount - Black" is never a word.

| Title | Words by default | Words with `'word_characters' => "'-"` |
|-------|------------------|----------------------------------------|
| Samsonite S'Cure Spinner | samsonite, s, cure, spinner | samsonite, s'cure, spinner |
| Sony WH-1000XM5 | sony, wh, 1000xm5 | sony, wh-1000xm5 |
| Auto's en fietsen | auto, s, en, fietsen | auto's, en, fietsen |
| Wall mount - Black | wall, mount, black | wall, mount, black |

What this means for the filters:

| Filter | Matches "Samsonite S'Cure Spinner" by default | Matches with `"'-"` |
|--------|-----------------------------------------------|---------------------|
| `whereHasWords('title', "s'cure")` | yes, searched as the words "s cure" | yes |
| `whereHasWords('title', 'cure')` | yes | no: "cure" is not a separate word |
| `whereDoesntHaveWords('title', 'cure')` | left out | not left out |
| `whereContains('title', 'cure')` | yes | yes |
| `whereContains('title', "s'c")` | yes, but it means "s" and "c" somewhere | yes, exactly "s'c" |

| Filter | Matches "Sony WH-1000XM5" by default | Matches with `"'-"` |
|--------|-------------------------------------|---------------------|
| `whereHasWords('title', 'wh-1000xm5')` | yes, searched as the words "wh 1000xm5" | yes |
| `whereHasWords('title', '1000xm5')` | yes | no: the word is "wh-1000xm5" |
| `whereContains('title', '1000xm')` | yes | yes |

Splitting (the default) finds more: a plural like "auto's" matches the word "auto", and a model number matches without its prefix. Keeping characters in words is stricter, which can be what you want when leaving products out: with `"'-"`, `whereDoesntHaveWords('title', 'cure')` does not remove "S'Cure". The same setting is used when writing documents and when filtering, so both always match. After changing it, send all documents to Meilisearch again.

#### Costs
The extra fields make the index larger and indexing slower, so only declare text filters for attributes you filter on, usually short ones like a title or brand name. Since Meilisearch 1.14, the package turns off facet search and comparisons for these fields, which keeps the extra size down.

### Geo search
Add a `_geo` attribute with `lat` and `lng` to your documents, and make `_geo` filterable and/or sortable:

```php
MeilisearchQuery::index('stores')
    ->whereGeoRadius(lat: 52.37, lng: 4.89, meters: 5000)
    ->whereGeoBoundingBox(topRight: [52.4, 5.0], bottomLeft: [52.3, 4.8])
    ->orderByGeoDistance(52.37, 4.89)
    ->get()
    ->first()
    ->getGeoDistance(); // distance in meters
```

Since Meilisearch 1.22, documents can contain GeoJSON in a `_geojson` attribute. Make `_geojson` filterable to filter with a polygon:

```php
MeilisearchQuery::index('stores')
    ->whereGeoPolygon([[52.5, 4.7], [52.5, 5.3], [51.9, 5.3], [51.9, 4.7]])
    ->get();
```

### Search options
```php
$results = MeilisearchQuery::index('products')
    ->search('running shoe')
    ->select(['id', 'title'])                 // only return these attributes
    ->matchingStrategy('all')                 // last (default), all or frequency (1.9+)
    ->showRankingScore()                      // relevancy between 0 and 1
    ->showRankingScoreDetails()               // relevancy per ranking rule (1.7+)
    ->rankingScoreThreshold(0.5)              // leave out less relevant results (1.9+)
    ->distinct('product_group')               // one result per product group (1.9+)
    ->locales(['nld'])                        // language of the search query (1.10+)
    ->highlight(['title'], '<mark>', '</mark>')
    ->crop(['description'], length: 20)
    ->showMatchesPosition()
    ->showPerformanceDetails()                // timing information (1.35+)
    ->withParameters(['someParameter' => 1])  // any other search parameter
    ->get();

$document = $results->first();
$document->getRankingScore();
$document->getRankingScoreDetails();
$document->getFormatted('title');             // highlighted or cropped value
$document->getMatchesPosition();

$results->getProcessingTimeMs();
$results->getFacetStats();                    // minimum and maximum of numeric facets
$results->getPerformanceDetails();
$results->getRawResponse();                   // the complete response
```

### Vector and hybrid search
Since Meilisearch 1.13, search can use embeddings. Configure an embedder in the index settings:

```php
'settings' => [
    'embedders' => [
        'default' => [
            'source' => 'openAi',
            'apiKey' => env('OPENAI_API_KEY'),
            'model' => 'text-embedding-3-small',
            'documentTemplate' => 'A product named {{doc.title}}: {{doc.description}}',
        ],
    ],
],
```

Then combine keyword and semantic search. A semantic ratio of `0.0` is keyword search only, `1.0` is semantic search only:

```php
MeilisearchQuery::index('products')
    ->search('something warm for the winter')
    ->hybrid(embedder: 'default', semanticRatio: 0.7)
    ->get();
```

With a `userProvided` embedder, you send the embeddings yourself: add them to your documents as `'_vectors' => ['default' => [0.1, 0.4, ...]]`, and search with your own vector:

```php
MeilisearchQuery::index('products')
    ->vector([0.1, 0.4, 0.2])
    ->hybrid('default', 1.0)
    ->retrieveVectors()                       // return the embeddings in getVectors()
    ->get()
    ->getSemanticHitCount();
```

### Similar documents
Find documents that are similar to a given document, using an embedder (Meilisearch 1.13+). Filters, limits and the ranking score options can be combined:

```php
MeilisearchQuery::index('products')
    ->similarTo(documentId: 15, embedder: 'default')
    ->where('in_stock', '=', true)
    ->limit(5)
    ->get();
```

### Disjunctive facets distribution

In the current version of Meilisearch, facets of an attribute are not returned when you are filtering on that specific attribute. See the following discussion: https://github.com/meilisearch/product/discussions/187

For example, when you run the above query, the colors `grey`, `silver`, `gold`, `yellow` are returned. Next, you only want to display the products with a `yellow` color. So you apply a filter:

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->where('color', '=', 'yellow')
    ->setFacets([
        'color',
        'brand',
        'size',
    ])
    ->get();
```

However when you do this, the facet `color` will now only return `yellow`. That makes it more difficult to display all the possible colors to the end-user. Thats why this package has a `keepFacetsInMetadata` method. You can apply filters inside this method, which will not be applied when fetching metadata.

Starting from Meilisearch version 1.1, this problem can be solved using the `multi-search` endpoint. This is how I solved this issue in this package. The package will make an extra query for every filter used in the query. But *all* queries are combined in a single request, to reduce the number of resources needed. Take a look at the following example:

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->keepFacetsInMetadata(function ($q) {
        $q->where('color', '=', 'yellow');
        $q->where('size', '=', 'XL');
    })
    ->setFacets([
        'color',
        'brand',
        'size',
    ])
    ->get();
```

This query will make the following requests:
- Get all brands, with products that are in the phones category and match color=yellow and size=XL
- Get all colors, with products that are in the phones category and match size=XL
- Get all sizes, with products that are in the phones category and match color=yellow

Since version 1.1 of Meilisearch, this is the recommended way of using multi-select facets.

### Federated search
Search several indexes at once and get one list of results, ranked by relevancy (Meilisearch 1.10+). Each query can have its own search query, filters and options. A weight above 1.0 ranks the results of a query higher, below 1.0 lower:

```php
$results = Meilisearch::federation()
    ->addQuery(MeilisearchQuery::index('products')->search('running shoe')->where('in_stock', '=', true))
    ->addQuery(MeilisearchQuery::index('articles')->search('running shoe'), weight: 0.5)
    ->limit(20)
    ->get();

foreach ($results as $document) {
    $document->getFederation()['indexUid']; // the index this result came from
}
```

Federated search options:

```php
Meilisearch::federation()
    ->addQuery(...)
    ->page(2, hitsPerPage: 20)                                       // exact pagination (1.34+), or limit()
    ->facetsByIndex(['products' => ['brand'], 'articles' => ['category']])  // 1.11+
    ->mergeFacets(maxValuesPerFacet: 100)                            // one facet distribution for all indexes (1.11+)
    ->distinct('product_group')                                      // over all indexes (1.40+)
    ->get();

$results->getFacetsByIndex();      // facets per index
$results->getFacetsDistribution(); // merged facets
```

Limits, pages and facets are set on the federation: on the individual queries they are ignored.

### Limits and offsets
Limits and offsets can easily be added to the query. The following query will return 10 results, starting from the 20th result:

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->limit(10)
    ->offset(20)
    ->get();
```

### Paginate the results
Just like using the Laravel querybuilder for the database, you can paginate the results coming from Meilisearch. Simply use the `paginate` method. When using this method, earlier calls to `limit` and `offset` are ignored.

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->paginate(10);
```

Optionally supply the name of the query-parameter to use to fetch the current page. 'page' is used by default.

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->paginate(10, 'pageNumber');
```

### Sort the results
#### In random order
Out of the box, Meilisearch does not offer the option to randomly order documents. However, sometimes you want to display a few random products. To make this possible, this package adds this functionality. Be aware that the package will make a query to your Meilisearch database *for every random element*, plus 1 extra query. So if you want to fetch 100 documents in random order, there will be 101 queries made. Meilisearch queries are very fast, however when you make this kind of number of queries, it can still become slow. So I recommend to use this method only with a low number of documents (less than 10), or for example cache the results.

```php
MeilisearchQuery::index('products')
    ->where('categories', '=', 'phones')
    ->inRandomOrder()
    ->limit(10)
    ->get();
```

## Indexes and tasks
```php
Meilisearch::getAllIndexes();                    // every index, all pages are fetched
Meilisearch::indexExists('products');
Meilisearch::getIndexInformation('products');    // uid, primary key, created and updated date
Meilisearch::createIndex('products', 'id');
Meilisearch::deleteIndex('products');
Meilisearch::updatePrimaryKey('products', 'sku');   // only while the index is empty

// create a new, empty index with the same primary key and settings (embedders excluded)
Meilisearch::copyIndex('products', 'products_new');

// swap the documents and settings of two indexes, or several pairs at once
Meilisearch::swapIndex('products', 'products_new');
Meilisearch::swapIndexes([['products', 'products_new'], ['brands', 'brands_new']]);

Meilisearch::renameIndex('products_new', 'products_2024');              // Meilisearch 1.18+
Meilisearch::swapIndex('products_new', 'products', rename: true);        // rename, 'products' must not exist (1.18+)
Meilisearch::compactIndex('products');                                   // reorganize storage for speed (1.23+)
Meilisearch::getIndexFields('products', ['filter' => ['filterable' => true]]);  // fields and their settings (1.33+)
```

A common way to reindex without downtime: copy the index, fill the copy, and swap it with the original.

```php
Meilisearch::copyIndex('products', 'products_new');
Meilisearch::addDocuments('products_new', $products)->wait();
Meilisearch::swapIndex('products', 'products_new')->wait();
Meilisearch::deleteIndex('products_new');
```

Most write operations in Meilisearch are asynchronous and return a `MeilisearchTask`. Use `wait()` to wait until the task is finished. Without arguments it waits indefinitely, or pass a maximum number of seconds:

```php
$task = Meilisearch::addDocuments('products', $products);

$task->wait();       // wait until the task succeeded
$task->wait(30);     // wait at most 30 seconds, throws TaskTimedOut otherwise
$task->wait(30, 250); // and check the status every 250 milliseconds
```

`wait()` throws `TaskFailed` when the task fails.

Tasks can be listed, cancelled and deleted with [filters](https://www.meilisearch.com/docs/reference/api/tasks#query-parameters):

```php
Meilisearch::getTasks(['statuses' => ['failed'], 'indexUids' => ['products'], 'limit' => 50]);
Meilisearch::getTasks(['reverse' => true]);                       // oldest first (1.12+)
Meilisearch::getTask(123);
Meilisearch::cancelTasks(['statuses' => ['enqueued'], 'indexUids' => ['products']]);
Meilisearch::deleteTasks(['beforeEnqueuedAt' => '2024-01-01T00:00:00Z']);

Meilisearch::getBatches(['indexUids' => ['products']]);           // tasks processed together (1.12+)
Meilisearch::getBatch(45);
```

## Instance management
```php
Meilisearch::getHealth();
Meilisearch::getVersion();
Meilisearch::getStats();                                        // all indexes
Meilisearch::getStats('products', ['sizeFormat' => 'human']);   // sizes like "12.5 MiB" (1.44+)

Meilisearch::createDump();       // to migrate to another Meilisearch version
Meilisearch::createSnapshot();   // 1.5+

// copy indexes to another Meilisearch instance (1.16+)
Meilisearch::export('https://other-meilisearch:7700', ['apiKey' => '...', 'indexes' => ['products*' => []]]);
```

Webhooks are called when tasks finish (Meilisearch 1.17+):

```php
$webhook = Meilisearch::createWebhook('https://example.com/meilisearch-hook', ['Authorization' => 'Bearer secret']);
Meilisearch::updateWebhook($webhook['uuid'], ['url' => 'https://example.com/other']);
Meilisearch::getWebhooks();
Meilisearch::deleteWebhook($webhook['uuid']);
```

API keys, for example a key that can only search (requires the master key):

```php
$key = Meilisearch::createKey(actions: ['search'], indexes: ['products'], expiresAt: null, options: ['name' => 'Frontend']);
$key['key']; // the API key

Meilisearch::getKeys();
Meilisearch::updateKey($key['uid'], ['description' => 'Used by the website']);
Meilisearch::deleteKey($key['uid']);
```

## Error handling
Every exception thrown by this package extends `Eelcol\LaravelMeilisearch\Exceptions\MeilisearchException`. When Meilisearch answers with an error, a `MeilisearchApiException` (or a more specific subclass, such as `IndexNotFound`, `IndexAlreadyExists`, `DocumentNotFound` or `MissingDocumentId`) is thrown. It contains the details Meilisearch returned:

```php
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;

try {
    Meilisearch::updateSettings('products', ['rankingRules' => ['unknown']]);
} catch (MeilisearchApiException $e) {
    $e->getMessage();     // the message from Meilisearch
    $e->getErrorCode();   // for example "invalid_settings_ranking_rules"
    $e->getErrorType();   // for example "invalid_request"
    $e->getErrorLink();   // link to the Meilisearch documentation
    $e->getHttpStatus();  // for example 400
}
```

Search errors throw `CannotFilterOnAttribute`, `CannotSortByAttribute`, `CannotSearchOnAttribute` or `InvalidQuery` (also a `MeilisearchApiException`, with the Meilisearch error code and HTTP status).

### Time-outs and connection problems
When Meilisearch does not answer in time, a `MeilisearchTimeout` is thrown. This happens in two situations:

| Situation | `getHttpStatus()` | `isClientTimeout()` |
|-----------|-------------------|---------------------|
| Meilisearch or a proxy in front of it answers with HTTP 408 (Request Timeout), 504 or 524 (Gateway Timeout) | 408, 504 or 524 | `false` |
| No answer within `timeout`, or no connection within `connect_timeout` (see [Setup .env](#setup-env)) | 0 | `true` |

```php
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchTimeout;

try {
    $results = MeilisearchQuery::index('products')->search('phone')->get();
} catch (MeilisearchTimeout $e) {
    $e->getMessage();         // "Meilisearch did not answer within 30 seconds (POST indexes/products/search)"
    $e->getHttpStatus();      // 0, 408, 504 or 524
    $e->isClientTimeout();    // true when there was no answer at all
    $e->getMethod();          // "POST"
    $e->getPath();            // "indexes/products/search"
    $e->getTimeoutSeconds();  // the time-out that was exceeded
}
```

`MeilisearchTimeout` extends `MeilisearchApiException`, so code that catches `MeilisearchApiException` also catches time-outs. When Meilisearch cannot be reached at all (wrong host, server down), a `MeilisearchConnectionFailed` is thrown.

A time-out of the package is something else than the `searchCutoffMs` setting of Meilisearch: with that setting, Meilisearch stops searching after the given time and returns the results it found so far, without an error.

## Features per Meilisearch version
The package works with Meilisearch 1.3 and newer. Some features need a newer Meilisearch version:

| Feature | Minimum Meilisearch version |
|---------|-----------------------------|
| All features not listed below | 1.3 |
| Settings `separatorTokens`, `nonSeparatorTokens`, `dictionary` | 1.4 |
| Filter values containing a backslash | 1.4 |
| `createSnapshot()` | 1.5 |
| Setting `proximityPrecision` | 1.6 |
| `showRankingScoreDetails()` | 1.7 |
| Setting `searchCutoffMs` | 1.8 |
| `rankingScoreThreshold()`, `distinct()`, `matchingStrategy('frequency')` | 1.9 |
| Setting `localizedAttributes` | 1.10 |
| `locales()` | 1.10 |
| Federated search: `Meilisearch::federation()` | 1.10 |
| Federated search: `facetsByIndex()`, `mergeFacets()` | 1.11 |
| `getBatches()`, `getBatch()`, task filter `reverse` | 1.12 |
| Settings `facetSearch`, `prefixSearch` | 1.12 |
| Setting `embedders` | 1.13 |
| `hybrid()`, `vector()`, `retrieveVectors()`, `similarTo()` | 1.13 |
| `getDocuments()` with `ids` | 1.14 |
| Filterable attributes as objects (`attributePatterns` and `features`) | 1.14 |
| `exhaustiveFacetCount` in facet search | 1.14 |
| String comparisons in filters, like `whereBetween('date', ['2024-01', '2024-06'])` | 1.15 |
| `getDocuments()` with `sort`, `export()` | 1.16 |
| Searchable attributes keep their order when changed | 1.16 |
| Webhooks | 1.17 |
| `whereStartsWith()`, `whereNotStartsWith()` | 1.17 |
| Text filters store fewer values (suffixes instead of all parts of words) | 1.17 |
| `renameIndex()`, `swapIndex(..., rename: true)` | 1.18 |
| `whereGeoPolygon()` | 1.22 |
| `compactIndex()` | 1.23 |
| `customMetadata` option for documents | 1.26 |
| `skipCreation` option for documents | 1.31 |
| `getIndexFields()` | 1.33 |
| Federated search: `page()` | 1.34 |
| `showPerformanceDetails()` | 1.35 |
| Federated search: `distinct()` | 1.40 |
| `getStats()` options `sizeFormat` and `showInternalDatabaseSizes` | 1.44 |
| Setting `wordPosition` | 1.58 |

## Upgrading from 2.x to 3.0
- PHP 8.2 or newer is required.
- Versions no longer follow the Meilisearch version. Require `^3.0` to receive all updates.
- Errors returned by Meilisearch now throw a `MeilisearchApiException` (or a subclass). Before, most errors were silently returned as data. For example, `getDocument()` for an unknown id now throws `DocumentNotFound`.
- All exceptions extend `MeilisearchException`, so they can be caught at once.
- Single quotes and backslashes in filter values are now escaped. Filters on values like `O'Neill` used to fail.
- `meilisearch:set-index-settings` now sends all changed settings in a single task, and nothing when the settings are up to date.
- `getStats()` and `getTasks()` accept options and filters; `getDocument()`, `deleteDocument()` and `deleteDocuments()` accept string ids. Existing calls keep working.

## Testing
The unit tests run without Meilisearch:

```
vendor/bin/phpunit --testsuite Unit
```

The feature tests need a running Meilisearch instance. `docker/test-matrix.sh` starts a container for each Meilisearch version and runs the complete test suite against it. Without arguments, it uses the versions in `docker/meilisearch-versions.txt`:

```
docker/test-matrix.sh              # every version in docker/meilisearch-versions.txt
docker/test-matrix.sh v1.13 v1.58  # specific versions
```

Tests for features that need a newer Meilisearch version are skipped on older versions.
