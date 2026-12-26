<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Traits;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Ruvelo\QueryCache\QueryCache;
use Ruvelo\QueryCache\Support\Packer;
use Ruvelo\QueryCache\Support\TagVersions;

/**
 * The caching half of the query builder: what to cache, for how long, under
 * which key and tags, and how to flush it. The same public methods as
 * rennokki/laravel-eloquent-query-cache's trait of the same name.
 *
 * For a class extending Illuminate\Database\Query\Builder.
 */
trait QueryCacheModule
{
    /**
     * How long to cache the results: seconds (negative: forever, 0: not at
     * all), an expiry time or an interval.
     *
     * @var int|DateTimeInterface|DateInterval|null
     */
    protected $cacheFor;

    /**
     * Tags for this query's results, to flush them on their own.
     *
     * @var array<int, string>|null
     */
    protected $cacheTags = null;

    /**
     * Tags every query of the model has: the model's class, by default.
     *
     * @var array<int, string>|null
     */
    protected $cacheBaseTags = null;

    /**
     * The cache store, from config/cache.php. Null: the package's store
     * setting, then the default store.
     *
     * @var string|null
     */
    protected $cacheDriver;

    /**
     * Starts each key. Null: the package's prefix setting ("leqc").
     *
     * @var string|null
     */
    protected $cachePrefix;

    /**
     * Keep keys readable instead of hashing them, to debug.
     *
     * @var bool
     */
    protected $cacheUsePlainKey = false;

    /**
     * Whether this query skips the cache.
     *
     * @var bool
     */
    protected $avoidCache = true;

    /**
     * Tags of the queries this one embeds through a subquery: selectSub,
     * withCount, joinSub, fromSub, whereIn with a query.
     *
     * @var list<string>
     */
    protected $cacheDependencyTags = [];

    /**
     * Get the results of a builder method through the cache.
     *
     * @param  array<int, mixed>  $columns
     * @return mixed
     */
    public function getFromQueryCache(string $method = 'get', array $columns = ['*'], ?string $id = null)
    {
        if (is_null($this->columns)) {
            $this->columns = $columns;
        }

        return $this->rememberInQueryCache($method, $this->getQueryCacheCallback($method, $columns, $id), $id);
    }

    /**
     * The callback that runs the query when the cache has nothing.
     *
     * @param  array<int, mixed>|string  $columns
     * @return Closure(): mixed
     */
    public function getQueryCacheCallback(string $method = 'get', $columns = ['*'], ?string $id = null)
    {
        return function () use ($method, $columns) {
            $avoided = $this->avoidCache;
            $this->avoidCache = true;

            try {
                return $this->{$method}($columns);
            } finally {
                $this->avoidCache = $avoided;
            }
        };
    }

    /**
     * The key the results are cached under, prefix included.
     */
    public function getCacheKey(string $method = 'get', ?string $id = null, ?string $appends = null): string
    {
        $key = $this->generateCacheKey($method, $id, $appends.$this->tagVersionsForQueryCacheKey());

        return $this->getCachePrefix().':'.$key;
    }

    /**
     * The key, hashed unless plain keys were asked for.
     */
    public function generateCacheKey(string $method = 'get', ?string $id = null, ?string $appends = null): string
    {
        $key = $this->generatePlainCacheKey($method, $id, $appends);

        if ($this->shouldUsePlainKey()) {
            return $key;
        }

        return hash('sha256', $key);
    }

    /**
     * The key before hashing: connection, database, method, SQL, bindings.
     */
    public function generatePlainCacheKey(string $method = 'get', ?string $id = null, ?string $appends = null): string
    {
        $connection = $this->connection;
        $name = $connection instanceof Connection ? $connection->getName() : get_class($connection);

        // The database name keeps apart tenants that share a connection
        // name and switch databases.
        $key = $name.':'.$connection->getDatabaseName().':'.$method.':'.$id.':'
            .$this->toSql().':'.serialize($this->getBindings());

        // fetchUsing() (Laravel 13) changes what a row looks like.
        $fetch = get_object_vars($this)['fetchUsing'] ?? [];

        if ($fetch !== []) {
            $key .= ':'.serialize($fetch);
        }

        return $key.$appends;
    }

    /**
     * Flush the results with any of these tags: the base tags when none
     * are given.
     *
     * @param  array<int, string>  $tags
     */
    public function flushQueryCache(array $tags = []): bool
    {
        if (! $tags) {
            $tags = $this->getCacheBaseTags() ?: [];
        }

        foreach ($tags as $tag) {
            $this->flushQueryCacheWithTag($tag);
        }

        return true;
    }

    /**
     * Flush the results with this tag.
     *
     * Works on every cache store. Inside a database transaction, it flushes
     * now and again after the commit, for results another request cached
     * from the data as it was before.
     */
    public function flushQueryCacheWithTag(string $tag): bool
    {
        $store = $this->cacheDriver;

        QueryCache::flush($tag, $store);

        $connection = $this->connection;

        if ($connection instanceof Connection && $this->queryCacheInTransaction()) {
            // Once per tag and transaction, not once per write.
            if (self::queryCacheWritten($connection, $tag.'|'.$store)) {
                $connection->afterCommit(fn () => QueryCache::flush($tag, $store));
            }
        }

        return true;
    }

    /**
     * Cache the results: seconds, an expiry time or an interval. A negative
     * number caches them forever, 0 not at all, null turns caching off.
     *
     * @param  int|DateTimeInterface|DateInterval|null  $time
     * @return $this
     */
    public function cacheFor($time)
    {
        $this->cacheFor = $time;
        $this->avoidCache = $time === null;

        return $this;
    }

    /**
     * Cache the results until they're flushed.
     *
     * @return $this
     */
    public function cacheForever()
    {
        return $this->cacheFor(-1);
    }

    /**
     * Skip the cache for this query.
     *
     * @return $this
     */
    public function dontCache(bool $avoidCache = true)
    {
        $this->avoidCache = $avoidCache;

        return $this;
    }

    /**
     * Skip the cache for this query: dontCache()'s other name.
     *
     * @return $this
     */
    public function doNotCache(bool $avoidCache = true)
    {
        return $this->dontCache($avoidCache);
    }

    /**
     * Start this query's key with another prefix.
     *
     * @return $this
     */
    public function cachePrefix(string $prefix)
    {
        $this->cachePrefix = $prefix;

        return $this;
    }

    /**
     * Tag the results, replacing the tags set before.
     *
     * @param  array<int, string>  $cacheTags
     * @return $this
     */
    public function cacheTags(array $cacheTags = [])
    {
        $this->cacheTags = $cacheTags;

        return $this;
    }

    /**
     * Add tags to the results.
     *
     * @param  array<int, string>  $cacheTags
     * @return $this
     */
    public function appendCacheTags(array $cacheTags = [])
    {
        $this->cacheTags = array_values(array_unique(array_merge($this->cacheTags ?? [], $cacheTags)));

        return $this;
    }

    /**
     * Cache in another store from config/cache.php.
     *
     * @return $this
     */
    public function cacheDriver(string $cacheDriver)
    {
        $this->cacheDriver = $cacheDriver;

        return $this;
    }

    /**
     * Set the tags every query of the model has.
     *
     * @param  array<int, string>  $tags
     * @return $this
     */
    public function cacheBaseTags(array $tags = [])
    {
        $this->cacheBaseTags = $tags;

        return $this;
    }

    /**
     * Keep the key readable instead of hashing it.
     *
     * @return $this
     */
    public function withPlainKey(bool $usePlainKey = true)
    {
        $this->cacheUsePlainKey = $usePlainKey;

        return $this;
    }

    /**
     * The cache store, without tags.
     *
     * @return Repository
     */
    public function getCacheDriver()
    {
        return QueryCache::store($this->cacheDriver);
    }

    /**
     * The cache store, with this query's tags when the store has tags.
     *
     * @return Repository
     */
    public function getCache()
    {
        $cache = $this->getCacheDriver();
        $tags = $this->getAllCacheTags();

        return $tags !== [] && $cache->supportsTags() ? $cache->tags($tags) : $cache;
    }

    /**
     * Whether this query skips the cache.
     */
    public function shouldAvoidCache(): bool
    {
        return $this->avoidCache || ! QueryCache::enabled();
    }

    /**
     * Whether the key stays readable.
     */
    public function shouldUsePlainKey(): bool
    {
        return $this->cacheUsePlainKey;
    }

    /**
     * @return int|DateTimeInterface|DateInterval|null
     */
    public function getCacheFor()
    {
        return $this->cacheFor;
    }

    /**
     * @return array<int, string>|null
     */
    public function getCacheTags()
    {
        return $this->cacheTags;
    }

    /**
     * @return array<int, string>|null
     */
    public function getCacheBaseTags()
    {
        return $this->cacheBaseTags;
    }

    public function getCachePrefix(): string
    {
        return $this->cachePrefix ?? QueryCache::prefix();
    }

    /**
     * Every tag the results are stored with: the query's tags, the model's
     * base tags, and the tags of the queries it reads through subqueries,
     * whereHas(), withCount() and unions. Flushing any of them flushes the
     * results.
     *
     * @return list<string>
     */
    public function getAllCacheTags(): array
    {
        $tags = array_merge(
            $this->getCacheTags() ?: [],
            $this->getCacheBaseTags() ?: [],
            $this->cacheDependencyTags,
            self::cacheTagsNestedIn($this),
        );

        return array_values(array_unique(array_map('strval', $tags)));
    }

    /**
     * Run the callback, or read its result from the cache.
     *
     * @param  string  $kind  What the callback returns: "rows" from runSelect(), "result" from a builder method
     */
    protected function rememberInQueryCache(string $method, Closure $callback, ?string $id = null, string $kind = 'result'): mixed
    {
        $time = $this->getCacheFor();

        if ($time === 0) {
            return $callback();
        }

        // After a write in this transaction, another request may have
        // cached the rows as they were: read the database until it commits.
        if ($this->queryCacheInTransaction() && self::queryCacheWrittenIn($this->connection)) {
            return $callback();
        }

        $cache = $this->getCache();
        $key = $this->getCacheKey($method, $id);
        $stored = $cache->get($key);

        // The kind tells raw rows (runSelect) from a method's result
        // (getFromQueryCache), which can share a key.
        if (is_array($stored) && array_key_exists('query-cache:'.$kind, $stored)) {
            return Packer::unpack($stored['query-cache:'.$kind]);
        }

        $value = $callback();

        // Rows read inside a transaction may never be committed.
        if ($this->queryCacheInTransaction() || ! Packer::packable($value)) {
            return $value;
        }

        $payload = ['query-cache:'.$kind => Packer::pack($value)];

        // "3600" from config(): the number it means.
        if (is_string($time) && is_numeric($time)) {
            $time = (int) $time;
        }

        if ($time === null || (is_int($time) && $time < 0)) {
            $cache->forever($key, $payload);
        } elseif (is_int($time) || $time instanceof DateTimeInterface || $time instanceof DateInterval) {
            $cache->put($key, $payload, $time);
        }

        return $value;
    }

    /**
     * Whether the connection is inside a transaction of the app's own (a
     * test's wrapping transaction doesn't count).
     */
    protected function queryCacheInTransaction(): bool
    {
        $connection = $this->connection;

        if ($connection->transactionLevel() === 0) {
            return false;
        }

        $container = Container::getInstance();

        if (! $container->bound('db.transactions')) {
            return true;
        }

        if (! $connection instanceof Connection) {
            return true;
        }

        $name = $connection->getName();

        return $container->make('db.transactions')
            ->callbackApplicableTransactions()
            ->contains(fn ($transaction) => $transaction->connection === $name);
    }

    /**
     * Stores without tags keep a version per tag in the key: see TagVersions.
     */
    private function tagVersionsForQueryCacheKey(): string
    {
        $cache = $this->getCacheDriver();
        $tags = $this->getAllCacheTags();

        if ($tags === [] || $cache->supportsTags()) {
            return '';
        }

        return ':v:'.implode(',', (new TagVersions($cache, QueryCache::prefix()))->of($tags));
    }

    /**
     * Tags of the cacheable queries a builder embeds and keeps as builders:
     * whereHas() and whereExists() subqueries, nested wheres, unions, and
     * the wheres of joins.
     *
     * @return list<string>
     */
    /**
     * The tags flushed in each connection's current transaction, keyed by
     * Laravel's record of that transaction, so a rolled-back one is forgotten.
     *
     * @var \WeakMap<object, array<string, true>>|null
     */
    private static ?\WeakMap $queryCacheWrites = null;

    /**
     * Record a flush inside the current transaction. True the first time
     * for this tag in this transaction.
     */
    private static function queryCacheWritten(Connection $connection, string $tag): bool
    {
        $transaction = self::queryCacheTransaction($connection);

        if ($transaction === null) {
            return true;
        }

        self::$queryCacheWrites ??= new \WeakMap;
        $tags = self::$queryCacheWrites[$transaction] ?? [];

        if (isset($tags[$tag])) {
            return false;
        }

        $tags[$tag] = true;
        self::$queryCacheWrites[$transaction] = $tags;

        return true;
    }

    /**
     * Whether the connection's current transaction has written.
     */
    private static function queryCacheWrittenIn(mixed $connection): bool
    {
        if (! $connection instanceof Connection || self::$queryCacheWrites === null) {
            return false;
        }

        $transaction = self::queryCacheTransaction($connection);

        return $transaction !== null && isset(self::$queryCacheWrites[$transaction]);
    }

    /**
     * Laravel's record of the connection's innermost transaction of the
     * app's own, or null.
     */
    private static function queryCacheTransaction(Connection $connection): ?object
    {
        $container = Container::getInstance();

        if ($connection->transactionLevel() === 0 || ! $container->bound('db.transactions')) {
            return null;
        }

        $name = $connection->getName();
        $transaction = $container->make('db.transactions')
            ->callbackApplicableTransactions()
            ->last(fn ($transaction) => $transaction->connection === $name);

        return is_object($transaction) ? $transaction : null;
    }

    private static function cacheTagsNestedIn(BaseBuilder $query): array
    {
        $tags = [];

        foreach ($query->wheres as $where) {
            if (isset($where['query'])) {
                $tags = array_merge($tags, self::cacheTagsOf($where['query']));
            }
        }

        foreach ($query->unions ?? [] as $union) {
            $tags = array_merge($tags, self::cacheTagsOf($union['query'] ?? null));
        }

        foreach ($query->joins ?? [] as $join) {
            $tags = array_merge($tags, self::cacheTagsOf($join));
        }

        return $tags;
    }

    /**
     * The tags a subquery adds to the query embedding it.
     *
     * @return list<string>
     */
    protected static function cacheTagsOf(mixed $query): array
    {
        if ($query instanceof EloquentBuilder) {
            $query = $query->getQuery();
        } elseif ($query instanceof Relation) {
            $query = $query->getBaseQuery();
        }

        if (! $query instanceof BaseBuilder) {
            return [];
        }

        if (method_exists($query, 'getAllCacheTags')) {
            return $query->getAllCacheTags();
        }

        return self::cacheTagsNestedIn($query);
    }
}
