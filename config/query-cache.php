<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | When false, every query goes to the database, whatever cacheFor() says.
    | Handy for local work or a test suite. Invalidation keeps running, so a
    | cache filled while this was true never serves stale results later.
    |
    */

    'enabled' => (bool) env('QUERY_CACHE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Store
    |--------------------------------------------------------------------------
    |
    | The cache store query results go to, from config/cache.php. Null uses
    | the default store. A model's $cacheDriver, or ->cacheDriver() on a
    | query, still picks another one.
    |
    */

    'store' => env('QUERY_CACHE_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Prefix
    |--------------------------------------------------------------------------
    |
    | Starts every key this package writes. "leqc" is the prefix
    | rennokki/laravel-eloquent-query-cache used. A model's $cachePrefix, or
    | ->cachePrefix() on a query, still picks another one for its results.
    |
    */

    'prefix' => env('QUERY_CACHE_PREFIX', 'leqc'),

];
