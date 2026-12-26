<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default & Fallback Content Locales
    |--------------------------------------------------------------------------
    |
    | These settings manage content translations independently from Laravel's
    | application locale (app.locale / app.fallback_locale).
    |
    */
    'default_locale' => 'ru',

    'fallback_locale' => 'ru',

    /*
    |--------------------------------------------------------------------------
    | Configured Content Locales
    |--------------------------------------------------------------------------
    |
    | Used directly when database locales are disabled or the locales table
    | does not exist / is empty.
    |
    */
    'locales' => [
        'ru' => [
            'name'        => 'Russian',
            'native_name' => 'Русский',
            'flag'        => 'ru',
            'enabled'     => true,
        ],
        'en' => [
            'name'        => 'English',
            'native_name' => 'English',
            'flag'        => 'gb',
            'enabled'     => true,
        ],
        'de' => [
            'name'        => 'German',
            'native_name' => 'Deutsch',
            'flag'        => 'de',
            'enabled'     => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback Behavior
    |--------------------------------------------------------------------------
    |
    | By default, a missing translation row falls back to fallback_locale,
    | while an existing row with an empty/null field preserves its empty state.
    | Set 'empty_as_missing' to true if empty strings/nulls should also fall back.
    |
    */
    'fallback' => [
        'enabled'          => true,
        'empty_as_missing' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Locale Column Name
    |--------------------------------------------------------------------------
    */
    'locale_column' => 'locale',

    /*
    |--------------------------------------------------------------------------
    | Database Locale Management
    |--------------------------------------------------------------------------
    |
    | When enabled and the table contains at least one row, content locales
    | are loaded from the database and cached via Cache::rememberForever().
    |
    */
    'database_locales'       => true,
    'database_locales_table' => 'translatable_locales',

    /*
    |--------------------------------------------------------------------------
    | Translatable Models Discovery (for Artisan migration generator)
    |--------------------------------------------------------------------------
    */
    'models' => [
        // \App\Models\Article::class,
    ],

    'model_paths' => [
        function_exists('app_path') ? app_path('Models') : 'app/Models',
    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Generator Options
    |--------------------------------------------------------------------------
    */
    'migrations' => [
        'anonymous'             => false,
        'default_string_length' => 255,
    ],

    /*
    |--------------------------------------------------------------------------
    | Serialization
    |--------------------------------------------------------------------------
    */
    'to_array_include_translations' => true,

    /*
    |--------------------------------------------------------------------------
    | Eloquent Query Interception
    |--------------------------------------------------------------------------
    */
    'query' => [
        'auto_intercept'  => true,
        'search_fallback' => true,
        'sort_fallback'   => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Form Builder Integration
    |--------------------------------------------------------------------------
    */
    'form' => [
        'switcher_position'       => 'top',
        'show_field_locale_badge' => true,
        'warn_unsupported_fields' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Grid Integration
    |--------------------------------------------------------------------------
    */
    'grid' => [
        'locale_query_key'    => '_locale',
        'empty_placeholder'   => '—',
        'show_fallback_badge' => false,
    ],
];
