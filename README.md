<p align="center">
  <a href="#moving-from-rennokkilaravel-eloquent-query-cache"><strong>Moving from rennokki/laravel-eloquent-query-cache</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#usage"><strong>Usage</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#invalidation"><strong>Invalidation</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="CHANGELOG.md"><strong>Changelog</strong></a>
</p>

<p align="center">
  <a href="https://github.com/Ruvelo/laravel-query-cache/actions/workflows/tests.yml"><img src="https://github.com/Ruvelo/laravel-query-cache/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/Laravel-12%20%7C%2013-3d4eff" alt="Laravel 12 | 13">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-3d4eff" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/PHPStan-level%208-3d4eff" alt="PHPStan level 8">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-Apache--2.0-3d4eff" alt="Apache 2.0 license"></a>
</p>

# Laravel Query Cache

Caches Eloquent query results, with the API of `rennokki/laravel-eloquent-query-cache`. That package stops at Laravel 12: it won't install on Laravel 13, and forced in, models with `$flushCacheOnUpdate` throw when they boot, and every cached query fails on its second read under Laravel 13's cache defaults. This one is for Laravel 12 and 13, and it fixes stale results the original left behind: mass updates, `whereHas()` and `withCount()`, transactions, and file or database cache stores, where a flush used to empty the whole store.

## Quick start

```
composer require ruvelo/laravel-query-cache
```

```php
use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Post extends Model
{
    use QueryCacheable;

    public $cacheFor = 3600;                      // cache every query for an hour
    protected static $flushCacheOnUpdate = true;  // and forget them when posts change
}
```

`Post::all()`, `Post::find(1)`, `Post::where('published', true)->paginate()`: the second time, they come from the cache. Create, update or delete a post, and they're read again. There's nothing to publish or configure.

Coming from rennokki/laravel-eloquent-query-cache? Swap the package; your models work as they are. See [Moving from rennokki/laravel-eloquent-query-cache](#moving-from-rennokkilaravel-eloquent-query-cache).

## What you get

- **The original's methods and properties**, with the same names and arguments. Its class names keep working too.
- **Laravel 13.** Models boot, and results are stored as plain arrays, so they read back under `'serializable_classes' => false`, Laravel 13's default.
- **Invalidation on every cache store.** Redis and Memcached flush by tag; file, database and DynamoDB stores get the same result, and nothing else in the store is touched.
- **No stale results from mass writes.** `Post::where(...)->update()`, `insert()`, `upsert()`, `increment()`, `delete()` and pivot writes flush the model, though they fire no model events.
- **No stale results from related models.** A query with `whereHas('comments')`, `withCount('comments')`, a subquery or a union is flushed when comments change, not only when posts do.
- **Transactions.** Rows read inside a transaction aren't cached, and flushes run again after the commit. Once a transaction has written, its own reads go to the database until it ends.
- **More is cached**: `pluck()` and `exists()` too.
- A config file with an on/off switch, a store and a prefix; `QueryCache::flush()` for any tag; `php artisan query-cache:flush`.

## Moving from rennokki/laravel-eloquent-query-cache

```
composer remove rennokki/laravel-eloquent-query-cache
composer require ruvelo/laravel-query-cache
```

That's all. `Rennokki\QueryCache\Traits\QueryCacheable`, `QueryCacheModule`, `Query\Builder`, `FlushQueryCacheObserver` and `Contracts\QueryCacheModuleInterface` answer as this package's classes, so models, custom observers and builders keep working. Nothing loads until an old name is used.

To have the code say what it runs, rewrite the class names:

```
php artisan query-cache:migrate --dry-run   # see what would change
php artisan query-cache:migrate
```

It rewrites `Rennokki\QueryCache\…` in your PHP files, and points out the settings below whose behaviour changed. `--path=app/Models` limits it, and `--force` skips the question.

Results the old package cached aren't read: the keys changed. They expire on their own, or `php artisan cache:clear` drops them.

### What changed, on purpose

Every method takes what it took, apart from these fixes:

| | rennokki/laravel-eloquent-query-cache | Now |
|---|---|---|
| Laravel 13 | Doesn't install. Forced in, models with `$flushCacheOnUpdate` throw a `LogicException` when they boot, and cached queries fail on their second read with `'serializable_classes' => false` | Supported |
| Flushing on a file, database or DynamoDB store | Emptied the whole store: every other value the app cached, rate limiter counts included | Flushes only the results with that tag |
| `Post::where(...)->update()`, `insert()`, `upsert()`, `delete()`, `increment()` | Fired no model events, so the cache kept stale results | Flush the model, when it has `$flushCacheOnUpdate` |
| `whereHas()`, `withCount()`, subqueries, unions | Tagged with the outer model only: a new comment left `Post::has('comments')` stale | Tagged with every model they read |
| Reads inside a transaction | Cached, even when the transaction rolled back | Not stored, and after a write in the transaction not read from the cache either. Flushes inside a transaction run again after the commit, on the model's own connection |
| `pluck()`, `exists()` | Not cached | Cached |
| `lockForUpdate()->cacheFor(60)` | Cached, so the lock was never taken | Locking reads always reach the database |
| `cacheFor(0)`, `$cacheFor = 0` | Cached forever | Not cached. `cacheForever()` or a negative number caches forever |
| `$cacheUsePlainKey = false` | Plain keys: having the property was enough | Hashed keys, as it says |
| `Post::flushQueryCache()` | Returned a query builder | Returns `true` |
| Cache keys | Connection, method, SQL, bindings | Also the database name, so tenants that switch databases on one connection don't share results |
| `protected $flushCacheOnUpdate` (not `static`) | Silently ignored | Read as meant: the model flushes. The documented form stays `protected static` |
| `$cacheFor = '3600'`, or `cacheForValue()` returning `config(...)` from `.env` | Cached: a numeric string is a number | The same: a numeric string is read as seconds |
| Pivot writes through a custom pivot class (`->using(...)`) | Never flushed | Flush the parent and the related model, when they flush on update |
| A custom `Query\Builder` overriding `get()` or `getFromQueryCache()` | Saw every read | Reads are cached at `runSelect()` (and `exists()`): override `rememberInQueryCache()` to change how a read is cached |
| Laravel | 10 to 12 | 12.8+ and 13 |

## Usage

### Caching

On a query:

```php
Post::cacheFor(60)->where('published', true)->get();          // seconds
Post::cacheFor(now()->addHour())->latest()->first();           // an expiry time
Post::cacheFor(new DateInterval('PT10M'))->count();            // an interval
Post::cacheForever()->pluck('title', 'id');                    // until it's flushed
```

Or for every query of a model, with a property:

```php
class Post extends Model
{
    use QueryCacheable;

    public $cacheFor = 3600;
}

Post::dontCache()->get();     // this one goes to the database (doNotCache() works too)
Post::cacheFor(60)->get();    // this one keeps its results for a minute
```

Every read is cached: `get()`, `first()`, `find()`, `pluck()`, `value()`, `exists()`, `count()` and the other aggregates, `paginate()`, `simplePaginate()`, `chunk()` and `lazy()` (it reads in chunks). `cursor()` streams rows one at a time and isn't cached. Eager loads use the related model's own settings. Locking reads (`lockForUpdate()`, `sharedLock()`) and reads on the write connection never come from the cache.

Results come back as they would from the database: models, with their casts and `afterQuery()` callbacks applied.

### Settings per model

Each setting is a property, or a method named after it with `Value` on the end, for a value that depends on the query:

| Property | Method | |
|---|---|---|
| `$cacheFor` | `cacheForValue($query)` | Seconds, an expiry time or an interval: caches every query |
| `$cacheTags` | `cacheTagsValue($query)` | Tags every query of the model gets |
| `$cachePrefix` | `cachePrefixValue($query)` | Starts each key; the config's prefix when unset |
| `$cacheDriver` | `cacheDriverValue($query)` | A store from config/cache.php; the config's store when unset |
| `$cacheUsePlainKey` | `cacheUsePlainKeyValue($query)` | `true` keeps keys readable, to debug |
| `static $flushCacheOnUpdate` | | `true` flushes the model's queries when it changes |

```php
class Post extends Model
{
    use QueryCacheable;

    protected $cacheDriver = 'redis';

    protected function cacheForValue($query)
    {
        return auth()->check() ? null : 300;   // guests get cached pages
    }
}
```

On a query, the same as methods: `cacheTags([...])`, `appendCacheTags([...])`, `cachePrefix('...')`, `cacheDriver('redis')`, `cacheBaseTags([...])`, `withPlainKey()`.

## Invalidation

### When models change

With `protected static $flushCacheOnUpdate = true;`, every cached query of the model is flushed when one of its rows is created, updated, deleted, force-deleted or restored, through Eloquent or straight through the query builder:

```php
$post->update(['title' => 'New']);                     // flushed
Post::where('draft', true)->update(['draft' => false]); // flushed too
Post::insert([...]);  Post::upsert([...], ['id']);  Post::whereKey(3)->delete();
$post->increment('views');  Post::truncate();
$post->labels()->attach($label);                       // flushes Label's queries, when Label flushes on update
$post->labelsUsing()->attach($label);                  // with a custom pivot class: flushes Post's and Label's
```

A pivot write without a custom pivot class goes through the related model's query builder, so it flushes the related model only: give it `$flushCacheOnUpdate` too, or add [relationship events](#relationship-events) to flush the parent. With a custom pivot class (`->using(LabelPivot::class)`), both sides are flushed.

Queries that read another model through `whereHas()`, `has()`, `withCount()`, a subquery, a join on a subquery or a union are flushed when either model changes.

Writes that don't go through the model, such as `DB::table('posts')->update()` or another app writing to the database, can't be seen. Flush after them with [`QueryCache::flush()`](#by-tag).

Writes flush the model's own store (`$cacheDriver`, else the config's). A single query cached in another store with `->cacheDriver('...')` isn't flushed by them: flush it with `QueryCache::flush($tag, store: '...')`, or give the model that store.

On Redis, tagged entries leave their tag sets behind as they expire. Schedule Laravel's `cache:prune-stale-tags` to clear them: `Schedule::command('cache:prune-stale-tags')->hourly();`

### By tag

Every query of a model has a base tag, the model's class name, plus any tags you give it:

```php
Post::cacheFor(3600)->cacheTags(['posts:featured'])->where('featured', true)->get();

Post::flushQueryCache(['posts:featured']);  // just those
Post::flushQueryCache();                    // every cached query of Post
Post::flushQueryCacheWithTag('posts:featured');
```

`QueryCache::flush()` does the same from anywhere, without a model:

```php
use Ruvelo\QueryCache\QueryCache;

QueryCache::flush('posts:featured');
QueryCache::flush([Post::class, Comment::class], store: 'redis');
```

From the command line, or a deploy script:

```
php artisan query-cache:flush Post Comment       # models: App\Models\Post, or a full class name
php artisan query-cache:flush --tag=posts:featured --store=redis
```

### Flushing less

Saving one post flushes every cached post query. To flush less, tag queries by what they read, and say which tags a change touches:

```php
class Post extends Model
{
    use QueryCacheable;

    protected static $flushCacheOnUpdate = true;

    public function getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array
    {
        return ["post:{$this->id}", 'posts:index'];
    }
}

Post::cacheFor(3600)->cacheTags(["post:{$id}"])->find($id);
Post::cacheFor(3600)->cacheTags(['posts:index'])->latest()->paginate();
```

A save then flushes only those tags: a cached query without one of them keeps its results until they expire, so tag every cached query of the model. Mass writes through the query builder don't know which rows they touched, so they still flush the base tag.

### Relationship events

To flush on `attach()`, `detach()`, `sync()` and `updateExistingPivot()` with the pivot's details, add [chelout/laravel-relationship-events](https://github.com/chelout/laravel-relationship-events) to the model. `getCacheTagsToInvalidateOnUpdate()` then receives the relation's name and the related models:

```php
use Chelout\RelationshipEvents\Concerns\HasBelongsToManyEvents;
use Chelout\RelationshipEvents\Traits\HasRelationshipObservables;

class Post extends Model
{
    use HasBelongsToManyEvents, HasRelationshipObservables, QueryCacheable;

    protected static $flushCacheOnUpdate = true;

    public function getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array
    {
        if ($relation === 'labels') {
            return ["post:{$this->id}:labels"];
        }

        return $this->getCacheBaseTags();
    }
}
```

### Your own observer

To change what happens on writes, extend the observer and return it:

```php
use Ruvelo\QueryCache\FlushQueryCacheObserver;

class PostCacheObserver extends FlushQueryCacheObserver
{
    public function updated(Model $model)
    {
        // Views change all the time, and no cached query shows them.
        if ($model->wasChanged(['title', 'body', 'published_at'])) {
            parent::updated($model);
        }
    }
}

class Post extends Model
{
    use QueryCacheable;

    protected static $flushCacheOnUpdate = true;

    protected static function getFlushQueryCacheObserver()
    {
        return PostCacheObserver::class;
    }
}
```

## Cache stores

Any store works. Redis, Memcached and the array store flush by tag. File, database and DynamoDB stores don't have tags, so each tag gets a version that's part of the key; flushing a tag gives it a new one. Nothing else in the store is touched.

On those stores, flushed results stay in the store, unread, until they expire. Results cached forever stay until `php artisan cache:clear`, so give them a time there.

To keep query results out of your app's default store:

```
QUERY_CACHE_STORE=redis
```

## Configuration

```
php artisan vendor:publish --tag=query-cache-config
```

| Key | Default | |
|---|---|---|
| `enabled` | `true` | `QUERY_CACHE_ENABLED`. When false, every query reads the database; flushes still run |
| `store` | `null` | `QUERY_CACHE_STORE`. A store from config/cache.php; null for the default store |
| `prefix` | `leqc` | `QUERY_CACHE_PREFIX`. Starts every key |

## Testing

Results cached during a test stay in the cache store for the next one, unless it's emptied between tests. The `array` store, which is `phpunit.xml`'s default, is. Or turn caching off for the suite:

```xml
<env name="QUERY_CACHE_ENABLED" value="false"/>
```

`DatabaseTransactions` and `RefreshDatabase` work: their wrapping transaction doesn't stop results from being cached.

## Laravel Boost

The package ships guidelines for [Laravel Boost](https://github.com/laravel/boost), so AI coding assistants in your project write code against this API. Run `php artisan boost:install` after installing.

## Requirements

- PHP 8.3+
- Laravel 12.8+ or 13

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Run `composer check` before sending a pull request.

## Credits

- [François Bultez](https://github.com/francoisbultez)
- The API is [rennokki/laravel-eloquent-query-cache](https://github.com/renoki-co/laravel-eloquent-query-cache)'s, by Alex Renoki and Renoki Co., Apache 2.0 licensed.

## License

Apache 2.0, as the original. See [LICENSE](LICENSE) and [NOTICE](NOTICE).
