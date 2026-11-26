# Changelog

All notable changes to this package. Since 3.0 this package follows [semantic versioning](https://semver.org).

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

### Changed
- PHP 8.2 is the minimum version.
- Meilisearch errors throw a `MeilisearchApiException` instead of being returned as data.
- `meilisearch:set-index-settings` uses `syncSettings()` and waits for index creation.
- The development container uses PHP 8.4.

### Fixed
- Single quotes and backslashes in filter values and attribute names are escaped.

## 2.3.12
- `getAllIndexes()` returns all indexes instead of the first 20. `indexExists()` and `getIndexInformation()` query the index directly.
- `MeilisearchTask::wait()` accepts a timeout and polling interval.
- `copyIndex()` copies all settings (except embedders) and waits for them to be applied.

## 2.3.11
- `syncSearchableAttributes()` and `syncRankingRules()` keep the order of the given list.

## 2.3.10
- Support Guzzle 8.
