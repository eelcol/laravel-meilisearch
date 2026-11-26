<?php

namespace Eelcol\LaravelMeilisearch\Connector\Traits;

use BadMethodCallException;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchResponse;
use Eelcol\LaravelMeilisearch\Connector\Models\MeilisearchTask;
use Eelcol\LaravelMeilisearch\Connector\Support\SettingsComparator;
use InvalidArgumentException;

/**
 * Index settings, see https://www.meilisearch.com/docs/reference/api/settings
 *
 * Every setting below gets three methods, for example for `synonyms`:
 * getSynonyms($index), updateSynonyms($index, $value) and resetSynonyms($index).
 *
 * @method mixed getDisplayedAttributes(string $index)
 * @method MeilisearchTask updateDisplayedAttributes(string $index, array $attributes)
 * @method MeilisearchTask resetDisplayedAttributes(string $index)
 * @method MeilisearchTask resetSearchableAttributes(string $index)
 * @method MeilisearchTask resetFilterableAttributes(string $index)
 * @method MeilisearchTask resetSortableAttributes(string $index)
 * @method MeilisearchTask resetRankingRules(string $index)
 * @method mixed getStopWords(string $index)
 * @method MeilisearchTask updateStopWords(string $index, array $stopWords)
 * @method MeilisearchTask resetStopWords(string $index)
 * @method mixed getSeparatorTokens(string $index)
 * @method MeilisearchTask updateSeparatorTokens(string $index, array $tokens)
 * @method MeilisearchTask resetSeparatorTokens(string $index)
 * @method mixed getNonSeparatorTokens(string $index)
 * @method MeilisearchTask updateNonSeparatorTokens(string $index, array $tokens)
 * @method MeilisearchTask resetNonSeparatorTokens(string $index)
 * @method mixed getDictionary(string $index)
 * @method MeilisearchTask updateDictionary(string $index, array $words)
 * @method MeilisearchTask resetDictionary(string $index)
 * @method mixed getSynonyms(string $index)
 * @method MeilisearchTask updateSynonyms(string $index, array $synonyms)
 * @method MeilisearchTask resetSynonyms(string $index)
 * @method mixed getDistinctAttribute(string $index)
 * @method MeilisearchTask updateDistinctAttribute(string $index, ?string $attribute)
 * @method MeilisearchTask resetDistinctAttribute(string $index)
 * @method mixed getProximityPrecision(string $index)
 * @method MeilisearchTask updateProximityPrecision(string $index, string $precision)
 * @method MeilisearchTask resetProximityPrecision(string $index)
 * @method mixed getTypoTolerance(string $index)
 * @method MeilisearchTask updateTypoTolerance(string $index, array $typoTolerance)
 * @method MeilisearchTask resetTypoTolerance(string $index)
 * @method mixed getFaceting(string $index)
 * @method MeilisearchTask updateFaceting(string $index, array $faceting)
 * @method MeilisearchTask resetFaceting(string $index)
 * @method mixed getPagination(string $index)
 * @method MeilisearchTask updatePagination(string $index, array $pagination)
 * @method MeilisearchTask resetPagination(string $index)
 * @method mixed getSearchCutoffMs(string $index)
 * @method MeilisearchTask updateSearchCutoffMs(string $index, ?int $milliseconds)
 * @method MeilisearchTask resetSearchCutoffMs(string $index)
 * @method mixed getLocalizedAttributes(string $index)
 * @method MeilisearchTask updateLocalizedAttributes(string $index, array $rules)
 * @method MeilisearchTask resetLocalizedAttributes(string $index)
 * @method mixed getFacetSearch(string $index)
 * @method MeilisearchTask updateFacetSearch(string $index, bool $enabled)
 * @method MeilisearchTask resetFacetSearch(string $index)
 * @method mixed getPrefixSearch(string $index)
 * @method MeilisearchTask updatePrefixSearch(string $index, string $prefixSearch)
 * @method MeilisearchTask resetPrefixSearch(string $index)
 * @method mixed getEmbedders(string $index)
 * @method MeilisearchTask updateEmbedders(string $index, array $embedders)
 * @method MeilisearchTask resetEmbedders(string $index)
 * @method mixed getWordPosition(string $index)
 * @method MeilisearchTask updateWordPosition(string $index, array $wordPosition)
 * @method MeilisearchTask resetWordPosition(string $index)
 */
trait ManagesSettings
{
    /**
     * All stable index settings: name in the settings object => route under /indexes/{uid}/settings/
     * The comment shows the first Meilisearch version that supports the setting.
     *
     * @return array<string, string>
     */
    public static function availableSettings(): array
    {
        return [
            'displayedAttributes' => 'displayed-attributes',
            'searchableAttributes' => 'searchable-attributes',
            'filterableAttributes' => 'filterable-attributes',
            'sortableAttributes' => 'sortable-attributes',
            'rankingRules' => 'ranking-rules',
            'stopWords' => 'stop-words',
            'synonyms' => 'synonyms',
            'distinctAttribute' => 'distinct-attribute',
            'typoTolerance' => 'typo-tolerance',
            'faceting' => 'faceting',
            'pagination' => 'pagination',
            'separatorTokens' => 'separator-tokens',           // 1.4
            'nonSeparatorTokens' => 'non-separator-tokens',    // 1.4
            'dictionary' => 'dictionary',                      // 1.4
            'proximityPrecision' => 'proximity-precision',     // 1.6
            'searchCutoffMs' => 'search-cutoff-ms',            // 1.8
            'localizedAttributes' => 'localized-attributes',   // 1.10
            'facetSearch' => 'facet-search',                   // 1.12
            'prefixSearch' => 'prefix-search',                 // 1.12
            'embedders' => 'embedders',                        // 1.13
            'wordPosition' => 'word-position',                 // 1.58
        ];
    }

    public function getSettings(string $index): MeilisearchResponse
    {
        return $this->request("indexes/" . $index . "/settings");
    }

    /**
     * Update several settings at once. Settings that are not given keep their value.
     */
    public function updateSettings(string $index, array $settings): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->patchRequest("indexes/" . $index . "/settings", $settings)
        );
    }

    /**
     * Reset all settings to their default values.
     */
    public function resetSettings(string $index): MeilisearchTask
    {
        return new MeilisearchTask(
            $this->deleteRequest("indexes/" . $index . "/settings")
        );
    }

    /**
     * Only update the settings that differ from the current settings, in a single task.
     * Returns null when everything is already up to date.
     *
     * Order matters for searchableAttributes, rankingRules and localizedAttributes,
     * but not for filterable/sortable/displayed attributes, stop words and tokens.
     * Embedder API keys are not compared, because Meilisearch only returns them masked.
     */
    public function syncSettings(string $index, array $settings): ?MeilisearchTask
    {
        $current = $this->getSettings($index)->getData();

        $changed = [];
        foreach ($settings as $setting => $value) {
            $this->assertKnownSetting($setting);

            if (SettingsComparator::differs($setting, $value, $current[$setting] ?? null)) {
                $changed[$setting] = $value;
            }
        }

        if (empty($changed)) {
            return null;
        }

        return $this->updateSettings($index, $changed);
    }

    /**
     * Get the value of a single setting, for example getSetting('products', 'synonyms').
     */
    public function getSetting(string $index, string $setting): mixed
    {
        $this->assertKnownSetting($setting);

        return $this->requestValue("indexes/" . $index . "/settings/" . self::availableSettings()[$setting]);
    }

    /**
     * Update a single setting. Object settings (typoTolerance, faceting, pagination,
     * embedders, wordPosition) are updated partially, like Meilisearch does.
     */
    public function updateSetting(string $index, string $setting, mixed $value): MeilisearchTask
    {
        $this->assertKnownSetting($setting);

        return $this->updateSettings($index, [$setting => $value]);
    }

    /**
     * Reset a single setting to its default value.
     */
    public function resetSetting(string $index, string $setting): MeilisearchTask
    {
        $this->assertKnownSetting($setting);

        return new MeilisearchTask(
            $this->deleteRequest("indexes/" . $index . "/settings/" . self::availableSettings()[$setting])
        );
    }

    public function __call(string $method, array $arguments): mixed
    {
        if (preg_match('/^(get|update|reset)([A-Z][A-Za-z]+)$/', $method, $matches)) {
            $setting = lcfirst($matches[2]);

            if (array_key_exists($setting, self::availableSettings())) {
                $index = $arguments[0] ?? throw new InvalidArgumentException("{$method}() expects an index name");

                return match ($matches[1]) {
                    'get' => $this->getSetting($index, $setting),
                    'update' => $this->updateSetting($index, $setting, $arguments[1] ?? null),
                    'reset' => $this->resetSetting($index, $setting),
                };
            }
        }

        throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', static::class, $method));
    }

    protected function assertKnownSetting(string $setting): void
    {
        if (!array_key_exists($setting, self::availableSettings())) {
            throw new InvalidArgumentException(
                "Unknown Meilisearch setting '{$setting}'. Known settings: " . implode(', ', array_keys(self::availableSettings()))
            );
        }
    }
}
