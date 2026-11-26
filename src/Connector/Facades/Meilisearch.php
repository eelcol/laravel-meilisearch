<?php

namespace Eelcol\LaravelMeilisearch\Connector\Facades;

use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchDocumentsCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchFacetValuesCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchIndexCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchQueryCollection;
use Eelcol\LaravelMeilisearch\Connector\Collections\MeilisearchTasksCollection;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchDocument;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchHealth;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchIndexItem;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchTask;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchFederatedSearch;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchMultiSearch;
use Eelcol\LaravelMeilisearch\Connector\Support\MeilisearchQuery;
use Illuminate\Support\Facades\Facade;

/**
 * @method static MeilisearchIndexCollection getAllIndexes()
 * @method static bool indexExists(string $index)
 * @method static MeilisearchIndexItem getIndexInformation(string $index)
 * @method static MeilisearchTask createIndex(string $index, string $primaryKey)
 * @method static MeilisearchTask deleteIndex(string $index)
 * @method static bool copyIndex(string $index, string $new_index_name)
 * @method static MeilisearchResponse getSettings(string $index)
 * @method static MeilisearchTask updateSettings(string $index, array $settings)
 * @method static MeilisearchTask resetSettings(string $index)
 * @method static MeilisearchTask|null syncSettings(string $index, array $settings)
 * @method static mixed getSetting(string $index, string $setting)
 * @method static MeilisearchTask updateSetting(string $index, string $setting, mixed $value)
 * @method static MeilisearchTask resetSetting(string $index, string $setting)
 * @method static mixed getDisplayedAttributes(string $index)
 * @method static MeilisearchTask updateDisplayedAttributes(string $index, array $attributes)
 * @method static MeilisearchTask resetDisplayedAttributes(string $index)
 * @method static MeilisearchTask resetSearchableAttributes(string $index)
 * @method static MeilisearchTask resetFilterableAttributes(string $index)
 * @method static MeilisearchTask resetSortableAttributes(string $index)
 * @method static MeilisearchTask resetRankingRules(string $index)
 * @method static mixed getStopWords(string $index)
 * @method static MeilisearchTask updateStopWords(string $index, array $stopWords)
 * @method static MeilisearchTask resetStopWords(string $index)
 * @method static mixed getSeparatorTokens(string $index)
 * @method static MeilisearchTask updateSeparatorTokens(string $index, array $tokens)
 * @method static MeilisearchTask resetSeparatorTokens(string $index)
 * @method static mixed getNonSeparatorTokens(string $index)
 * @method static MeilisearchTask updateNonSeparatorTokens(string $index, array $tokens)
 * @method static MeilisearchTask resetNonSeparatorTokens(string $index)
 * @method static mixed getDictionary(string $index)
 * @method static MeilisearchTask updateDictionary(string $index, array $words)
 * @method static MeilisearchTask resetDictionary(string $index)
 * @method static mixed getSynonyms(string $index)
 * @method static MeilisearchTask updateSynonyms(string $index, array $synonyms)
 * @method static MeilisearchTask resetSynonyms(string $index)
 * @method static mixed getDistinctAttribute(string $index)
 * @method static MeilisearchTask updateDistinctAttribute(string $index, ?string $attribute)
 * @method static MeilisearchTask resetDistinctAttribute(string $index)
 * @method static mixed getProximityPrecision(string $index)
 * @method static MeilisearchTask updateProximityPrecision(string $index, string $precision)
 * @method static MeilisearchTask resetProximityPrecision(string $index)
 * @method static mixed getTypoTolerance(string $index)
 * @method static MeilisearchTask updateTypoTolerance(string $index, array $typoTolerance)
 * @method static MeilisearchTask resetTypoTolerance(string $index)
 * @method static mixed getFaceting(string $index)
 * @method static MeilisearchTask updateFaceting(string $index, array $faceting)
 * @method static MeilisearchTask resetFaceting(string $index)
 * @method static mixed getPagination(string $index)
 * @method static MeilisearchTask updatePagination(string $index, array $pagination)
 * @method static MeilisearchTask resetPagination(string $index)
 * @method static mixed getSearchCutoffMs(string $index)
 * @method static MeilisearchTask updateSearchCutoffMs(string $index, ?int $milliseconds)
 * @method static MeilisearchTask resetSearchCutoffMs(string $index)
 * @method static mixed getLocalizedAttributes(string $index)
 * @method static MeilisearchTask updateLocalizedAttributes(string $index, array $rules)
 * @method static MeilisearchTask resetLocalizedAttributes(string $index)
 * @method static mixed getFacetSearch(string $index)
 * @method static MeilisearchTask updateFacetSearch(string $index, bool $enabled)
 * @method static MeilisearchTask resetFacetSearch(string $index)
 * @method static mixed getPrefixSearch(string $index)
 * @method static MeilisearchTask updatePrefixSearch(string $index, string $prefixSearch)
 * @method static MeilisearchTask resetPrefixSearch(string $index)
 * @method static mixed getEmbedders(string $index)
 * @method static MeilisearchTask updateEmbedders(string $index, array $embedders)
 * @method static MeilisearchTask resetEmbedders(string $index)
 * @method static mixed getWordPosition(string $index)
 * @method static MeilisearchTask updateWordPosition(string $index, array $wordPosition)
 * @method static MeilisearchTask resetWordPosition(string $index)
 * @method static MeilisearchTask swapIndex(string $indexA, string $indexB)
 * @method static MeilisearchTask addDocument(string $index, mixed $data)
 * @method static MeilisearchTask addDocuments(string $index, mixed $data)
 * @method static MeilisearchDocumentsCollection getDocuments(string $index, array $query)
 * @method static MeilisearchDocument getDocument(string $index, int $id)
 * @method static MeilisearchTask deleteDocument(string $index, int $id)
 * @method static MeilisearchTask deleteDocuments(string $index, array $ids)
 * @method static MeilisearchTask deleteFromQuery(MeilisearchQuery $query)
 * @method static MeilisearchFacetValuesCollection searchFacetValues(string $index, string $facetName, string $facetQuery = '', array $options = [])
 * @method static MeilisearchQuery query(string $index)
 * @method static MeilisearchQueryCollection searchDocuments(MeilisearchQuery $query)
 * @method static MeilisearchQueryCollection multipleSearchDocuments(MeilisearchMultiSearch $search)
 * @method static MeilisearchFederatedSearch federation()
 * @method static MeilisearchQueryCollection federatedSearch(MeilisearchFederatedSearch $search)
 * @method static MeilisearchTask updateFilterableAttributes(string $index, array $attributes)
 * @method static MeilisearchResponse getFilterableAttributes(string $index)
 * @method static MeilisearchTask|null syncFilterableAttributes(string $index, array $attributes)
 * @method static MeilisearchTask updateSearchableAttributes(string $index, array $attributes)
 * @method static MeilisearchResponse getSearchableAttributes(string $index)
 * @method static MeilisearchTask|null syncSearchableAttributes(string $index, array $attributes)
 * @method static MeilisearchTask updateSortableAttributes(string $index, array $attributes)
 * @method static MeilisearchResponse getSortableAttributes(string $index)
 * @method static MeilisearchTask|null syncSortableAttributes(string $index, array $attributes)
 * @method static MeilisearchTask updateRankingRules(string $index, array $attributes)
 * @method static MeilisearchResponse getRankingRules(string $index)
 * @method static MeilisearchTask|null syncRankingRules(string $index, array $attributes)
 * @method static MeilisearchTask setMaxTotalHits(string $index, int $max_total_hits)
 * @method static MeilisearchResponse getPaginationSettings(string $index)
 * @method static MeilisearchTask setMaxValuesPerFacet(string $index, int $max_values_per_facet)
 * @method static MeilisearchResponse getFacetingSettings(string $index)
 * @method static MeilisearchHealth getHealth()
 * @method static MeilisearchTask getTask(int $taskId)
 * @method static MeilisearchTasksCollection getTasks()
 * @method static string getVersion()
 *
 * @see MeilisearchConnector
 */
class Meilisearch extends Facade
{
    protected static function getFacadeAccessor()
    {
        return 'meilisearch';
    }
}