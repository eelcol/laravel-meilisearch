<?php

namespace Eelcol\LaravelMeilisearch\Connector\Support;

/**
 * Decides whether a desired index setting differs from the current value,
 * taking into account how Meilisearch interprets each setting.
 */
class SettingsComparator
{
    /**
     * Settings that are a set: the order of the items has no meaning.
     */
    public const UNORDERED = [
        'displayedAttributes',
        'filterableAttributes',
        'sortableAttributes',
        'stopWords',
        'separatorTokens',
        'nonSeparatorTokens',
        'dictionary',
    ];

    /**
     * Settings that are objects which Meilisearch updates partially:
     * only the keys that are given have to match.
     */
    public const PARTIAL = [
        'typoTolerance',
        'faceting',
        'pagination',
        'embedders',
        'wordPosition',
    ];

    /**
     * Keys that Meilisearch never returns in readable form and are therefore not compared.
     */
    public const IGNORED_KEYS = [
        'apiKey',
    ];

    public static function differs(string $setting, mixed $desired, mixed $current): bool
    {
        // null resets a setting to its default, which cannot be compared
        if (is_null($desired)) {
            return true;
        }

        if (in_array($setting, self::PARTIAL, true) && is_array($desired) && is_array($current)) {
            return !self::containsSubset($desired, $current);
        }

        if ($setting === 'synonyms' && is_array($desired) && is_array($current)) {
            return self::normalizeSynonyms($desired) !== self::normalizeSynonyms($current);
        }

        if (in_array($setting, self::UNORDERED, true) && is_array($desired) && is_array($current)) {
            return self::sortedCanonical($desired) !== self::sortedCanonical($current);
        }

        return self::canonical($desired) !== self::canonical($current);
    }

    /**
     * Compare two lists as sets. The items may be strings or (since Meilisearch 1.14) objects.
     */
    public static function sameItemsIgnoringOrder(array $a, mixed $b): bool
    {
        return is_array($b) && self::sortedCanonical($a) === self::sortedCanonical($b);
    }

    protected static function containsSubset(array $desired, array $current): bool
    {
        foreach ($desired as $key => $value) {
            if (in_array($key, self::IGNORED_KEYS, true)) {
                continue;
            }

            if (!array_key_exists($key, $current)) {
                return false;
            }

            if (is_array($value) && !array_is_list($value) && is_array($current[$key])) {
                if (!self::containsSubset($value, $current[$key])) {
                    return false;
                }

                continue;
            }

            if (self::canonical($value) !== self::canonical($current[$key])) {
                return false;
            }
        }

        return true;
    }

    protected static function normalizeSynonyms(array $synonyms): array
    {
        $normalized = [];
        foreach ($synonyms as $word => $list) {
            $list = (array) $list;
            sort($list);
            $normalized[$word] = $list;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @return array<string>
     */
    protected static function sortedCanonical(array $items): array
    {
        $items = array_map(fn ($item) => self::canonical($item), array_values($items));
        sort($items);

        return $items;
    }

    /**
     * A string representation where the key order of objects does not matter.
     */
    protected static function canonical(mixed $value): string
    {
        return json_encode(self::sortKeys($value));
    }

    protected static function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => self::sortKeys($item), $value);
    }
}
