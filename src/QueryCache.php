<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache;

use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Ruvelo\QueryCache\Support\TagVersions;

/**
 * The package's settings, and flushing by tag on any cache store.
 *
 *     QueryCache::flush(['App\Models\Post']);
 *     QueryCache::flush('featured', store: 'redis');
 */
final class QueryCache
{
    /**
     * Flush the cached results with any of these tags.
     *
     * Stores with tags (Redis, Memcached, array) flush them natively, as
     * Cache::tags($tag)->flush() would. The others (database, file,
     * DynamoDB) give each tag a new version, which drops the results that
     * have it and nothing else in the store.
     *
     * @param  string|array<int, string>  $tags
     * @param  string|null  $store  A store from config/cache.php; null for the package's.
     */
    public static function flush(string|array $tags, ?string $store = null): void
    {
        $cache = self::store($store);

        foreach ((array) $tags as $tag) {
            if ($cache->supportsTags()) {
                $cache->tags($tag)->flush();
            } else {
                (new TagVersions($cache, self::prefix()))->flush($tag);
            }
        }
    }

    /**
     * The cache store results go to: the given one, else the package's
     * "store" setting, else the default store.
     */
    public static function store(?string $store = null): Repository
    {
        /** @var Repository */
        return Container::getInstance()->make('cache')->store($store ?? self::config('store'));
    }

    /**
     * Whether queries may be served from the cache at all.
     */
    public static function enabled(): bool
    {
        return (bool) (self::config('enabled') ?? true);
    }

    /**
     * Starts every key the package writes.
     */
    public static function prefix(): string
    {
        $prefix = self::config('prefix');

        return is_string($prefix) && $prefix !== '' ? $prefix : 'leqc';
    }

    private static function config(string $key): mixed
    {
        $container = Container::getInstance();

        return $container->bound('config') ? $container->make('config')->get('query-cache.'.$key) : null;
    }
}
