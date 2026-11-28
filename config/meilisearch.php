<?php

return [
    'host' => env('MEILISEARCH_HOST'),
    'key' => env('MEILISEARCH_KEY', null),

    // seconds to wait for an answer, and to wait for a connection. A time-out throws
    // Eelcol\LaravelMeilisearch\Exceptions\MeilisearchTimeout
    'timeout' => env('MEILISEARCH_TIMEOUT', 30),
    'connect_timeout' => env('MEILISEARCH_CONNECT_TIMEOUT', 10),

    /*
     * Text filters: whereHasWords(), whereContains() and their negations.
     * See "Text filters" in the readme of eelcol/laravel-meilisearch.
     * Changing these options requires that the documents are sent to Meilisearch again.
     */
    'text_filters' => [
        // 'auto' uses 'suffixes' on Meilisearch 1.17+ and 'substrings' on older versions
        'strategy' => env('MEILISEARCH_TEXT_FILTER_STRATEGY', 'auto'),

        // the maximum number of words in a stored word sequence, null for no maximum.
        // Longer sequences in whereHasWords() still work, see the readme.
        'max_phrase_words' => 10,

        // the minimum length of a part of a word for whereContains()
        'min_length' => 2,

        // characters that are part of a word instead of separating words, for example "'-"
        // to keep "S'Cure" and "WH-1000XM5" as one word. By default, every character that is
        // not a letter or a number separates words, like Meilisearch does when searching.
        'word_characters' => '',
    ],
];
