<?php

namespace Eelcol\LaravelMeilisearch\Connector\Support;

use InvalidArgumentException;

/**
 * Text filters: filter on whole words, word sequences and parts of words in an attribute,
 * something Meilisearch filters cannot do on their own.
 *
 * For every declared attribute, extra fields are added to the documents:
 * - "{attribute}__words": every sequence of consecutive words, used by whereHasWords()
 * - "{attribute}__contains": parts of every word, used by whereContains()
 *
 * The same tokenizer is used when writing documents and when filtering,
 * so the stored values and the filter values always match.
 */
class TextFilters
{
    public const WORDS = 'words';
    public const CONTAINS = 'contains';

    /**
     * Meilisearch 1.17+: store the suffixes of every word and filter with STARTS WITH.
     */
    public const STRATEGY_SUFFIXES = 'suffixes';

    /**
     * Older versions: store every part of every word and filter with =.
     */
    public const STRATEGY_SUBSTRINGS = 'substrings';

    public const DEFAULTS = [
        'strategy' => 'auto',
        'max_phrase_words' => 10,
        'min_length' => 2,
        'word_characters' => '',
    ];

    protected const FIELD_SEPARATOR = '__';

    public static function fieldName(string $attribute, string $type): string
    {
        return $attribute . self::FIELD_SEPARATOR . $type;
    }

    public static function isTextFilterField(string $field): bool
    {
        return str_ends_with($field, self::FIELD_SEPARATOR . self::WORDS)
            || str_ends_with($field, self::FIELD_SEPARATOR . self::CONTAINS);
    }

    /**
     * Remove the generated fields from a document.
     */
    public static function strip(array $document): array
    {
        foreach (array_keys($document) as $key) {
            if (is_string($key) && self::isTextFilterField($key)) {
                unset($document[$key]);
            }
        }

        return $document;
    }

    /**
     * Normalize a declaration to [attribute => [types]].
     * Accepted: ['title'] (both types), ['title' => 'words'], ['title' => ['words', 'contains']].
     *
     * @return array<string, array<string>>
     */
    public static function normalizeDeclaration(array $declaration): array
    {
        $normalized = [];

        foreach ($declaration as $key => $value) {
            if (is_int($key)) {
                $attribute = $value;
                $types = [self::WORDS, self::CONTAINS];
            } else {
                $attribute = $key;
                $types = (array) $value;
            }

            foreach ($types as $type) {
                if (!in_array($type, [self::WORDS, self::CONTAINS], true)) {
                    throw new InvalidArgumentException(
                        "Unknown text filter type '{$type}' for '{$attribute}', use 'words' and/or 'contains'"
                    );
                }
            }

            $normalized[$attribute] = array_values(array_unique($types));
        }

        return $normalized;
    }

    /**
     * The names of the generated fields for a declaration, for the filterable attributes.
     *
     * @return array<string>
     */
    public static function fieldNames(array $declaration): array
    {
        $fields = [];
        foreach (self::normalizeDeclaration($declaration) as $attribute => $types) {
            foreach ($types as $type) {
                $fields[] = self::fieldName($attribute, $type);
            }
        }

        return $fields;
    }

    /**
     * Add the generated fields to a document. Attributes that are missing from the document
     * are skipped, so a partial update without the attribute keeps the stored fields.
     */
    public static function addFields(array $document, array $declaration, array $options): array
    {
        $options += self::DEFAULTS;

        foreach (self::normalizeDeclaration($declaration) as $attribute => $types) {
            if (!array_key_exists($attribute, $document)) {
                continue;
            }

            $words = self::tokenize(self::toText($document[$attribute]), (string) $options['word_characters']);

            if (in_array(self::WORDS, $types, true)) {
                $document[self::fieldName($attribute, self::WORDS)] = self::phrases($words, $options['max_phrase_words']);
            }

            if (in_array(self::CONTAINS, $types, true)) {
                $document[self::fieldName($attribute, self::CONTAINS)] = self::parts(
                    $words,
                    $options['strategy'],
                    (int) $options['min_length']
                );
            }
        }

        return $document;
    }

    /**
     * Split a text into lowercase words. Everything that is not a letter or number separates words,
     * so "WH-1000XM5" becomes ["wh", "1000xm5"] and "No 5" becomes ["no", "5"].
     *
     * Characters in $wordCharacters are part of a word instead: with "'-", "S'Cure" stays "s'cure"
     * and "WH-1000XM5" stays "wh-1000xm5". Words without any letter or number, like a loose "-",
     * are left out.
     *
     * @return array<string>
     */
    public static function tokenize(string $text, string $wordCharacters = ''): array
    {
        $extra = $wordCharacters === '' ? '' : preg_quote($wordCharacters, '/');
        $words = preg_split('/[^\p{L}\p{N}' . $extra . ']+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn (string $word) => preg_match('/[\p{L}\p{N}]/u', $word) === 1));
    }

    /**
     * Every sequence of consecutive words, with at most $maxWords words (null: no maximum).
     *
     * @param array<string> $words
     * @return array<string>
     */
    public static function phrases(array $words, ?int $maxWords): array
    {
        $phrases = [];
        $count = count($words);

        for ($start = 0; $start < $count; $start++) {
            $phrase = [];
            for ($end = $start; $end < $count; $end++) {
                if (!is_null($maxWords) && count($phrase) >= $maxWords) {
                    break;
                }

                $phrase[] = $words[$end];
                $phrases[] = implode(' ', $phrase);
            }
        }

        return array_values(array_unique($phrases));
    }

    /**
     * The parts of every word that whereContains() can find.
     *
     * @param array<string> $words
     * @return array<string>
     */
    public static function parts(array $words, string $strategy, int $minLength): array
    {
        $parts = [];

        foreach ($words as $word) {
            $length = mb_strlen($word);

            // a word shorter than the minimum is stored as a whole, so it can still be found
            if ($length <= $minLength) {
                $parts[] = $word;
                continue;
            }

            for ($start = 0; $start <= $length - $minLength; $start++) {
                if ($strategy === self::STRATEGY_SUFFIXES) {
                    $parts[] = mb_substr($word, $start);
                    continue;
                }

                for ($partLength = $minLength; $start + $partLength <= $length; $partLength++) {
                    $parts[] = mb_substr($word, $start, $partLength);
                }
            }
        }

        return array_values(array_unique($parts));
    }

    /**
     * Split a phrase that is longer than the stored maximum into overlapping phrases of the
     * maximum length. A title that contains all of them contains the complete phrase.
     *
     * @param array<string> $words
     * @return array<string>
     */
    public static function phrasesToMatch(array $words, ?int $maxWords): array
    {
        if (is_null($maxWords) || count($words) <= $maxWords) {
            return [implode(' ', $words)];
        }

        $phrases = [];
        for ($start = 0; $start + $maxWords <= count($words); $start++) {
            $phrases[] = implode(' ', array_slice($words, $start, $maxWords));
        }

        return $phrases;
    }

    protected static function toText(mixed $value): string
    {
        if (is_array($value)) {
            return implode(' ', array_map(fn ($item) => self::toText($item), $value));
        }

        if (is_null($value) || is_bool($value)) {
            return '';
        }

        return (string) $value;
    }
}
