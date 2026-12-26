<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Traits;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\FlushQueryCacheObserver;
use Ruvelo\QueryCache\Query\Builder;

/**
 * Caches a model's queries.
 *
 *     class Post extends Model
 *     {
 *         use QueryCacheable;
 *
 *         public $cacheFor = 3600;                      // every query, for an hour
 *         protected static $flushCacheOnUpdate = true;  // flushed on every write
 *     }
 *
 *     Post::cacheFor(60)->where('published', true)->get();
 *
 * The same properties and methods as rennokki/laravel-eloquent-query-cache's
 * trait of the same name.
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> cacheFor(int|\DateTimeInterface|\DateInterval|null $time)
 * @method static \Illuminate\Database\Eloquent\Builder<static> cacheForever()
 * @method static \Illuminate\Database\Eloquent\Builder<static> dontCache(bool $avoidCache = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static> doNotCache(bool $avoidCache = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static> cachePrefix(string $prefix)
 * @method static \Illuminate\Database\Eloquent\Builder<static> cacheTags(array<int, string> $cacheTags = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static> appendCacheTags(array<int, string> $cacheTags = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static> cacheDriver(string $cacheDriver)
 * @method static \Illuminate\Database\Eloquent\Builder<static> cacheBaseTags(array<int, string> $tags = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static> withPlainKey(bool $usePlainKey = true)
 */
trait QueryCacheable
{
    /**
     * Set while this model saves or deletes with its events on, so the
     * query builder leaves the flush to the observer.
     *
     * @internal
     */
    protected bool $queryCacheEventedWrite = false;

    /**
     * Boot the trait.
     *
     * @return void
     */
    public static function bootQueryCacheable()
    {
        if (! static::flushesQueryCacheOnUpdate()) {
            return;
        }

        // Laravel 13 refuses observe() while the model boots (it creates an
        // instance), which crashed rennokki/laravel-eloquent-query-cache:
        // wait until it has booted.
        static::whenBooted(static function (): void {
            static::observe(static::getFlushQueryCacheObserver());
        });

        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::registerModelEvent($event, static function (self $model): void {
                $model->queryCacheEventedWrite = true;
            });
        }

        foreach (['created', 'updated', 'deleted', 'saved', 'restored', 'forceDeleted'] as $event) {
            static::registerModelEvent($event, static function (self $model): void {
                $model->queryCacheEventedWrite = false;
            });
        }
    }

    /**
     * Flush the model's cached queries with any of these tags: all of
     * them (its base tags) when none are given.
     *
     * @param  array<int, string>  $tags
     */
    public static function flushQueryCache(array $tags = []): bool
    {
        $query = static::query()->getQuery();

        return $query instanceof Builder && $query->flushQueryCache($tags);
    }

    /**
     * Flush the model's cached queries with this tag.
     */
    public static function flushQueryCacheWithTag(string $tag): bool
    {
        $query = static::query()->getQuery();

        return $query instanceof Builder && $query->flushQueryCacheWithTag($tag);
    }

    /**
     * Whether writes flush this model's cached queries.
     *
     * @internal
     */
    public static function queryCacheFlushesOnWrite(): bool
    {
        return static::flushesQueryCacheOnUpdate();
    }

    /**
     * Whether writes flush this model's cached queries: the
     * $flushCacheOnUpdate property.
     */
    protected static function flushesQueryCacheOnUpdate(): bool
    {
        // An optional property, declared by the models that want it. As in
        // the old package it's static; one declared without `static` reads
        // as intended instead of crashing the model.
        if (! property_exists(static::class, 'flushCacheOnUpdate')) {
            return false;
        }

        $property = new \ReflectionProperty(static::class, 'flushCacheOnUpdate');

        return (bool) ($property->isStatic() ? $property->getValue() : $property->getDefaultValue());
    }

    /**
     * The observer class that flushes the cache when the model changes.
     *
     * @return class-string|object
     */
    protected static function getFlushQueryCacheObserver()
    {
        return FlushQueryCacheObserver::class;
    }

    /**
     * Tags every query of the model has: its class name, by default.
     * Flushing them flushes all of its cached queries.
     *
     * @return array<int, string>
     */
    protected function getCacheBaseTags(): array
    {
        return [
            (string) static::class,
        ];
    }

    /**
     * The tags to flush when the model is created, updated, deleted or
     * restored. With chelout/laravel-relationship-events, also when a
     * belongsToMany or morphToMany relation is attached, detached or has
     * its pivot updated: $relation names it, $pivotedModels holds the
     * related models.
     *
     * @param  string|null  $relation
     * @param  Collection<int, Model>|null  $pivotedModels
     * @return array<int, string>
     */
    public function getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array
    {
        return $this->getCacheBaseTags();
    }

    /**
     * Whether a write through the query builder is this model's own save or
     * delete; clears the mark.
     *
     * @internal
     */
    public function takeQueryCacheEventedWrite(): bool
    {
        $evented = $this->queryCacheEventedWrite;
        $this->queryCacheEventedWrite = false;

        return $evented;
    }

    /**
     * {@inheritdoc}
     *
     * @return Builder
     */
    protected function newBaseQueryBuilder()
    {
        $connection = $this->getConnection();

        $builder = new Builder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
        );

        $builder->dontCache();

        if (property_exists($this, 'cacheFor')) {
            $builder->cacheFor($this->cacheFor);
        }

        if (method_exists($this, 'cacheForValue')) {
            $builder->cacheFor($this->cacheForValue($builder));
        }

        if (property_exists($this, 'cacheTags')) {
            $builder->cacheTags($this->cacheTags);
        }

        if (method_exists($this, 'cacheTagsValue')) {
            $builder->cacheTags($this->cacheTagsValue($builder));
        }

        if (property_exists($this, 'cachePrefix')) {
            $builder->cachePrefix($this->cachePrefix);
        }

        if (method_exists($this, 'cachePrefixValue')) {
            $builder->cachePrefix($this->cachePrefixValue($builder));
        }

        if (property_exists($this, 'cacheDriver')) {
            $builder->cacheDriver($this->cacheDriver);
        }

        if (method_exists($this, 'cacheDriverValue')) {
            $builder->cacheDriver($this->cacheDriverValue($builder));
        }

        if (property_exists($this, 'cacheUsePlainKey')) {
            $builder->withPlainKey((bool) $this->cacheUsePlainKey);
        }

        if (method_exists($this, 'cacheUsePlainKeyValue')) {
            $builder->withPlainKey((bool) $this->cacheUsePlainKeyValue($builder));
        }

        $tags = $this->getCacheBaseTags();

        if (static::flushesQueryCacheOnUpdate()) {
            $builder->flushQueryCacheOnWrite($tags, $this);
        }

        return $builder->cacheBaseTags($tags);
    }
}
