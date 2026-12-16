<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Contracts;

/**
 * A query builder that caches its results: see the QueryCacheModule trait.
 */
interface QueryCacheModuleInterface
{
    /**
     * The key before hashing: connection, database, method, SQL, bindings.
     */
    public function generatePlainCacheKey(string $method = 'get', ?string $id = null, ?string $appends = null): string;

    /**
     * The callback that runs the query when the cache has nothing.
     *
     * @param  array<int, mixed>|string  $columns
     * @return \Closure(): mixed
     */
    public function getQueryCacheCallback(string $method = 'get', $columns = ['*'], ?string $id = null);
}
