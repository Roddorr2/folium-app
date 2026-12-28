<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Catalog Search Engine Configuration (RF4.1 / RNF4.3 / SRCH-01)
    |--------------------------------------------------------------------------
    |
    | Supported drivers: "database", "meilisearch".
    | When "meilisearch" is selected and "fallback_to_database" is enabled,
    | any outage or timeout automatically degrades to DatabaseSearcher with
    | observable logging and response headers.
    |
    */
    'driver' => env('SEARCH_DRIVER', 'database'),

    'fallback_to_database' => filter_var(env('SEARCH_FALLBACK_TO_DATABASE', true), FILTER_VALIDATE_BOOL),

    'meilisearch' => [
        'host' => rtrim((string) env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'), '/'),
        'key' => (string) env('MEILISEARCH_KEY', ''),
        'index' => (string) env('MEILISEARCH_INDEX', 'works'),
        'timeout' => (float) env('MEILISEARCH_TIMEOUT', 1.5),
    ],
];
