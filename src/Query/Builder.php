<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Query;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Support\Collection;
use Ruvelo\QueryCache\Contracts\QueryCacheModuleInterface;
use Ruvelo\QueryCache\Traits\QueryCacheModule;

/**
 * The query builder of models that use QueryCacheable.
 *
 * Reads go through the cache at runSelect(), so get(), first(), find(),
 * pluck(), value(), count() and the other aggregates, paginate() and
 * chunk() are all cached, and exists() too. Locking reads
 * (lockForUpdate(), sharedLock()) and reads on the write connection never
 * are.
 *
 * Writes (insert, update, upsert, delete, truncate, increment...) flush the
 * model's base tags when it has $flushCacheOnUpdate: mass updates and quiet
 * saves fire no model events, so its observer never sees them.
 */
class Builder extends BaseBuilder implements QueryCacheModuleInterface
{
    use QueryCacheModule;

    /**
     * Tags to flush after a write: the base tags of a model that has
     * $flushCacheOnUpdate. Passed on to newQuery(), so pivot writes
     * (attach, detach, sync) flush them too.
     *
     * @var list<string>|null
     */
    protected $cacheWriteTags = null;

    /**
     * The model these writes come from, to tell its own saves (which its
     * observer flushes, with its own tags) from mass writes.
     */
    protected ?Model $cacheWriteModel = null;

    /**
     * Flush these tags after each write through this builder.
     *
     * @param  array<int, string>  $tags
     * @return $this
     */
    public function flushQueryCacheOnWrite(array $tags, ?Model $model = null)
    {
        $this->cacheWriteTags = array_values($tags);
        $this->cacheWriteModel = $model;

        return $this;
    }

    /**
     * {@inheritdoc}
     *
     * @return array<int, mixed>
     */
    protected function runSelect()
    {
        if (! $this->queryCacheReadable()) {
            return parent::runSelect();
        }

        return $this->rememberInQueryCache('get', fn () => parent::runSelect(), null, 'rows');
    }

    /**
     * {@inheritdoc}
     */
    public function exists()
    {
        if (! $this->queryCacheReadable()) {
            return parent::exists();
        }

        // The key comes from the SQL, so let beforeQuery() callbacks add
        // their constraints first.
        $this->applyBeforeQueryCallbacks();

        return (bool) $this->rememberInQueryCache('exists', fn () => parent::exists());
    }

    /**
     * {@inheritdoc}
     */
    public function useWritePdo()
    {
        // Reads that need the write connection want fresh rows.
        $this->dontCache();

        parent::useWritePdo();

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function selectSub($query, $as)
    {
        $base = $query instanceof BaseBuilder ? $query : null;

        if ($base !== null && method_exists($base, 'getCacheTags')) {
            $this->appendCacheTags($base->getCacheTags() ?? []);
        }

        return parent::selectSub($query, $as);
    }

    /**
     * {@inheritdoc}
     *
     * @return array<int, mixed>
     */
    protected function parseSub($query)
    {
        // Subqueries become SQL here: keep their tags, so flushing what
        // they read also flushes this query.
        $this->cacheDependencyTags = array_values(array_unique(array_merge(
            $this->cacheDependencyTags,
            self::cacheTagsOf($query),
        )));

        return parent::parseSub($query);
    }

    /**
     * {@inheritdoc}
     */
    public function newQuery()
    {
        $query = parent::newQuery();

        if ($query instanceof self) {
            $query->cacheDriver = $this->cacheDriver;
            $query->cacheWriteTags = $this->cacheWriteTags;
            $query->cacheWriteModel = $this->cacheWriteModel;
        }

        return $query;
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     */
    public function insert(array $values)
    {
        return $this->flushQueryCacheAfterWrite(parent::insert($values));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     */
    public function insertOrIgnore(array $values)
    {
        return $this->flushQueryCacheAfterWrite(parent::insertOrIgnore($values));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     */
    public function insertGetId(array $values, $sequence = null)
    {
        return $this->flushQueryCacheAfterWrite(parent::insertGetId($values, $sequence));
    }

    /**
     * Laravel 13's insert that returns the rows, also what Eloquent saves
     * a model with $refreshes through.
     *
     * @param  array<mixed>  $values
     * @param  non-empty-array<int, non-empty-string>  $returning
     * @return Collection<int, \stdClass>
     */
    public function insertReturning(array $values, array $returning = ['*'])
    {
        return $this->flushQueryCacheAfterWrite(parent::insertReturning($values, $returning));
    }

    /**
     * @param  array<mixed>  $values
     * @param  non-empty-array<int, non-empty-string>  $returning
     * @param  non-empty-array<int, non-empty-string>|non-empty-string|null  $uniqueBy
     * @return Collection<int, \stdClass>
     */
    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        return $this->flushQueryCacheAfterWrite(parent::insertOrIgnoreReturning($values, $returning, $uniqueBy));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<int, string>  $columns
     */
    public function insertUsing(array $columns, $query)
    {
        return $this->flushQueryCacheAfterWrite(parent::insertUsing($columns, $query));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<int, string>  $columns
     */
    public function insertOrIgnoreUsing(array $columns, $query)
    {
        return $this->flushQueryCacheAfterWrite(parent::insertOrIgnoreUsing($columns, $query));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     */
    public function update(array $values)
    {
        return $this->flushQueryCacheAfterWrite(parent::update($values));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     */
    public function updateFrom(array $values)
    {
        return $this->flushQueryCacheAfterWrite(parent::updateFrom($values));
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        // It reads before it writes: a cached answer could make it insert a
        // row that's already there.
        $avoided = $this->avoidCache;
        $this->avoidCache = true;

        try {
            return parent::updateOrInsert($attributes, $values);
        } finally {
            $this->avoidCache = $avoided;
        }
    }

    /**
     * {@inheritdoc}
     *
     * @param  array<mixed>  $values
     * @param  non-empty-array<int, non-empty-string>|non-empty-string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null)
    {
        return $this->flushQueryCacheAfterWrite(parent::upsert($values, $uniqueBy, $update));
    }

    /**
     * {@inheritdoc}
     */
    public function delete($id = null)
    {
        return $this->flushQueryCacheAfterWrite(parent::delete($id));
    }

    /**
     * {@inheritdoc}
     */
    public function truncate()
    {
        parent::truncate();

        $this->flushQueryCacheAfterWrite(null);
    }

    /**
     * Whether this read may come from the cache.
     */
    protected function queryCacheReadable(): bool
    {
        // A locking read must reach the database to take its lock, even when
        // cacheFor() came after lockForUpdate() and turned the cache back on.
        return ! $this->shouldAvoidCache() && $this->lock === null && ! $this->useWritePdo;
    }

    /**
     * Flush the write tags, unless the write is a model's own save or
     * delete: its observer flushes then, with the tags it chooses.
     *
     * @template TResult
     *
     * @param  TResult  $result
     * @return TResult
     */
    protected function flushQueryCacheAfterWrite(mixed $result): mixed
    {
        if (! $this->cacheWriteTags) {
            return $result;
        }

        $model = $this->cacheWriteModel;

        if ($model !== null && method_exists($model, 'takeQueryCacheEventedWrite') && $model->takeQueryCacheEventedWrite()) {
            return $result;
        }

        $this->flushQueryCache($this->cacheWriteTags);

        return $result;
    }
}
