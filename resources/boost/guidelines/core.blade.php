## ruvelo/laravel-query-cache

Caches Eloquent query results, flushed by tag when models change. It replaces `rennokki/laravel-eloquent-query-cache`: same properties and methods, and its `Rennokki\QueryCache\…` class names still resolve. Write new code against `Ruvelo\QueryCache\…`.

### Caching

@verbatim
<code-snippet name="Model" lang="php">
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Post extends Model
{
    use QueryCacheable;

    public $cacheFor = 3600;                      // every query, for an hour; omit to cache per query
    protected static $flushCacheOnUpdate = true;  // flush on create, update, delete, restore and mass writes
}
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Queries" lang="php">
Post::cacheFor(60)->where('published', true)->get();   // seconds, a DateTimeInterface or a DateInterval
Post::cacheForever()->pluck('title', 'id');            // until flushed; cacheFor(0) does NOT cache
Post::dontCache()->get();                               // skip the cache for this query
Post::cacheFor(3600)->cacheTags(['posts:featured'])->where('featured', true)->get();

Post::flushQueryCache(['posts:featured']);              // these tags
Post::flushQueryCache();                                // every cached query of the model (tag: Post::class)
\Ruvelo\QueryCache\QueryCache::flush('posts:featured'); // from anywhere, any store
</code-snippet>
@endverbatim

- Every read is cached: `get()`, `first()`, `find()`, `pluck()`, `value()`, `exists()`, aggregates, `paginate()`. Locking reads (`lockForUpdate()`) never are.
- With `$flushCacheOnUpdate`, writes through the model or its query builder flush it, mass `update()`, `insert()`, `upsert()`, `delete()` and pivot writes included. Writes through `DB::table()` don't: call `QueryCache::flush(Post::class)` after them.
- Queries with `whereHas()`, `withCount()`, subqueries or unions are flushed when the models they read change too; no extra tags needed.
- Per-model settings: `$cacheFor`, `$cacheTags`, `$cachePrefix`, `$cacheDriver`, `$cacheUsePlainKey`, or methods `cacheForValue($query)` and so on for values that depend on the request.
- To flush less on save, override `getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array` and tag every cached query with those tags.
- Every cache store works, file and database included; flushing never empties the rest of the store.
- Config: `QUERY_CACHE_ENABLED`, `QUERY_CACHE_STORE`, `QUERY_CACHE_PREFIX`. `php artisan query-cache:flush Post` or `--tag=...`.

### Moving from rennokki/laravel-eloquent-query-cache

`composer remove rennokki/laravel-eloquent-query-cache && composer require ruvelo/laravel-query-cache`; existing models keep working. `php artisan query-cache:migrate` rewrites the old class names (`--dry-run` first).
