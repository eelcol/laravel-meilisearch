# Changelog

All notable changes to this package. Since 3.0 this package follows [semantic versioning](https://semver.org).

## 3.2.1

### Fixed
- `inRandomOrder()` and `MeilisearchMultiSearch` failed with "Undefined array key facetDistribution" on Meilisearch 1.47 and newer, which leaves out `facetDistribution` when a query asks for no facets.
- `inRandomOrder()` requested page 0 when the first document was picked, which returns nothing: the result had one document less than requested, and the first document was never picked.

## 3.2.0

### Added
- `MeilisearchTimeout` exception for time-outs, with the HTTP status (408, 504 or 524, or 0 when there was no answer at all), method, path and the time-out that was exceeded. It extends `MeilisearchApiException`.
- `MeilisearchConnectionFailed` exception when Meilisearch cannot be reached.
- Options `timeout` (default 30 seconds) and `connect_timeout` (default 10 seconds) in `config/meilisearch.php`, or `MEILISEARCH_TIMEOUT` and `MEILISEARCH_CONNECT_TIMEOUT` in `.env`.

### Fixed
- An HTTP 408 on a search was reported as `InvalidQuery`, often without a message. It now throws `MeilisearchTimeout`.
- Time-outs and connection problems threw Laravel's `ConnectionException`. They now throw `MeilisearchTimeout` or `MeilisearchConnectionFailed`, with the original exception as previous.
- Server errors (HTTP 5xx) on searches and multi-searches were silently returned as an empty result. They now throw a `MeilisearchApiException`.
- `InvalidQuery` now contains the Meilisearch error code, type, link and HTTP status.

## 3.1.0

### Added
- Text filter option `word_characters`: characters that are part of a word instead of separating words, for example `"'-"` to keep "S'Cure" and "WH-1000XM5" as one word. The default is unchanged: every character that is not a letter or a number separates words.

## 3.0.0

Requires PHP 8.2 or newer. Supports Meilisearch 1.3 and newer, tested up to 1.58. See "Upgrading from 2.x to 3.0" in the readme.

### Added
- All index settings: get, update and reset methods for every setting (`getSynonyms`, `updateStopWords`, `resetTypoTolerance`, ...), plus `getSetting`, `updateSetting`, `resetSetting`, `resetSettings` and `syncSettings`.
- `syncSettings()` only sends the settings that changed, in a single task.
- Filterable attributes can be objects with `attributePatterns` and `features` (Meilisearch 1.14+).
- The `settings` key in index config files accepts any Meilisearch setting.
- `MeilisearchException` base class for all exceptions, and `MeilisearchApiException` with the Meilisearch error code, type, link and HTTP status.
- `DocumentNotFound` exception.
- `docker/test-matrix.sh` runs the test suite against several Meilisearch versions.
- Search options on the query builder: `select`, `showRankingScore`, `showRankingScoreDetails`, `rankingScoreThreshold`, `matchingStrategy`, `distinct`, `locales`, `highlight`, `crop`, `showMatchesPosition`, `showPerformanceDetails` and `withParameters` for anything else.
- Vector and hybrid search: `hybrid`, `vector`, `retrieveVectors`, and `similarTo` for similar documents.
- Filters: `whereBetween`, `whereExists`, `whereNotExists`, `whereStartsWith`, `whereNotStartsWith`, `whereRaw`, `orWhereRaw`, `whereGeoRadius`, `whereGeoBoundingBox`, `whereGeoPolygon`, and sorting with `orderByGeoDistance`.
- Federated search with `Meilisearch::federation()`: weights per query, `limit`, `page`, `facetsByIndex`, `mergeFacets` and `distinct`.
- Text filters: `whereHasWords`, `whereDoesntHaveWords`, `whereContains` and `whereDoesntContain` filter on whole words, word sequences and parts of words. Declared with the `HasMeilisearchTextFilters` trait on Eloquent models, `'model'` or `'text_filters'` in the index config, or `Meilisearch::withTextFilters()` for arrays. Works on all supported Meilisearch versions; uses fewer values on 1.17+.
- `facetValues()` on the query builder, and an options argument for `searchFacetValues()`.
- Documents: `updateDocument(s)` for partial updates, `deleteAllDocuments`, options `primaryKey`, `customMetadata` and `skipCreation`, string ids, and query options for `getDocument`.
- Indexes: `renameIndex`, `swapIndexes`, `swapIndex(..., rename: true)`, `updatePrimaryKey`, `compactIndex` and `getIndexFields`.
- Tasks and batches: filters for `getTasks`, `cancelTasks`, `deleteTasks`, `getBatches` and `getBatch`.
- Instance: `createDump`, `createSnapshot`, `export`, webhooks, API keys, and options for `getStats`.
- Document accessors: `getRankingScore`, `getRankingScoreDetails`, `getFormatted`, `getMatchesPosition`, `getVectors`, `getGeoDistance`, `getFederation`.
- Result accessors: `getProcessingTimeMs`, `getFacetStats`, `getSemanticHitCount`, `getPerformanceDetails`, `getRequestUid`, `getRawResponse`.

### Changed
- PHP 8.2 is the minimum version.
- Meilisearch errors throw a `MeilisearchApiException` instead of being returned as data.
- `meilisearch:set-index-settings` uses `syncSettings()` and waits for index creation.
- The development container uses PHP 8.4.

### Fixed
- A request to a route that does not exist in the Meilisearch version (HTTP 404 without body) now throws a `MeilisearchApiException` instead of returning an empty result.
- `MeilisearchDocumentsCollection::getNextPage()` sent page parameters that the documents route does not accept.
- Single quotes and backslashes in filter values and attribute names are escaped.
- The extra queries for disjunctive facets (`keepFacetsInMetadata`) now use the same `searchOnAttributes`, matching strategy, locales and hybrid settings as the main query, so the facet counts match.

## 2.3.12
- `getAllIndexes()` returns all indexes instead of the first 20. `indexExists()` and `getIndexInformation()` query the index directly.
- `MeilisearchTask::wait()` accepts a timeout and polling interval.
- `copyIndex()` copies all settings (except embedders) and waits for them to be applied.

## 2.3.11
- `syncSearchableAttributes()` and `syncRankingRules()` keep the order of the given list.

## 2.3.10
- Support Guzzle 8.
