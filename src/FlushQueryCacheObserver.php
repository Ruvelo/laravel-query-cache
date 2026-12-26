<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Ruvelo\QueryCache\Query\Builder;

/**
 * Flushes a model's cached queries when it changes: what $flushCacheOnUpdate
 * turns on. The tags come from the model's getCacheTagsToInvalidateOnUpdate().
 *
 * The belongsToMany and morphToMany methods answer the events of
 * chelout/laravel-relationship-events, when the model uses it.
 */
class FlushQueryCacheObserver
{
    /**
     * @return void
     */
    public function created(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * @return void
     */
    public function updated(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * @return void
     */
    public function deleted(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * @return void
     */
    public function forceDeleted(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * @return void
     */
    public function restored(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function belongsToManyAttached($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function belongsToManyDetached($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function belongsToManyUpdatedExistingPivot($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function morphToManyAttached($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function morphToManyDetached($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * @param  string  $relation
     * @param  array<int, mixed>  $ids
     * @return void
     */
    public function morphToManyUpdatedExistingPivot($relation, Model $model, $ids)
    {
        $this->invalidateCache($model, $relation, $this->pivoted($model, $relation, $ids));
    }

    /**
     * Flush the tags the model gives for this change.
     *
     * @param  string|null  $relation
     * @param  Collection<int, Model>|null  $pivotedModels
     *
     * @throws LogicException When the model gives no tags.
     */
    protected function invalidateCache(Model $model, $relation = null, $pivotedModels = null): void
    {
        $class = get_class($model);

        if (! method_exists($model, 'getCacheTagsToInvalidateOnUpdate')) {
            throw new LogicException("{$class} doesn't use QueryCacheable: this observer can't flush its cache.");
        }

        $tags = $model->getCacheTagsToInvalidateOnUpdate($relation, $pivotedModels);

        if (! $tags) {
            throw new LogicException("Automatic invalidation for {$class} needs at least one tag: getCacheBaseTags() or getCacheTagsToInvalidateOnUpdate() returned none.");
        }

        // Through the model's own connection, so a write on another one
        // (Post::on('tenant')) flushes again when that one commits.
        $query = $model->newQueryWithoutScopes()->getQuery();

        if ($query instanceof Builder) {
            $query->flushQueryCache($tags);

            return;
        }

        $flush = [$model, 'flushQueryCache'];

        if (is_callable($flush)) {
            $flush($tags);
        }
    }

    /**
     * The related models an attach, detach or pivot update touched.
     *
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Model>
     */
    protected function pivoted(Model $model, string $relation, $ids): Collection
    {
        return $model->{$relation}()->findMany($ids);
    }
}
