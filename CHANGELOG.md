# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.0] - 2026-12-26

### Fixed

- `insertReturning()` and `insertOrIgnoreReturning()` (Laravel 13) flush like the other writes. Eloquent saves models with `$refreshes` through the first, and `saveOrIgnore()` through the second, so those saves left stale results.
- Pivot writes through a custom pivot class (`->using(...)`): `attach()`, `detach()`, `sync()` and `updateExistingPivot()` now flush the parent and the related model, when they flush on update. They saved the pivot model through its own builder and flushed nothing.
- A model written on another connection (`Post::on('tenant')`, `setConnection()`) inside a transaction flushes again when that connection commits. The observer flushed through the default connection, so the after-commit flush never ran.
- `protected $flushCacheOnUpdate = true;` without `static` no longer crashes the model on its first query: it's read as meant.
- A cache time given as a numeric string (`'3600'`, from `config()` and `.env`) caches, as it did in rennokki/laravel-eloquent-query-cache.
- Once a transaction has written, its own reads skip the cache until it ends, so another request caching the rows as they were can't hand them back to it.
- Inside a transaction, each tag's after-commit flush is registered once, not once per write.

### Changed

- README: custom pivot classes, `cursor()` and `lazy()`, a query-level `cacheDriver()`, `cache:prune-stale-tags` on Redis, and the new rows of "What changed".
- The test suite only runs against Redis when `REDIS_HOST` is set, and uses database 15 (`REDIS_TEST_DATABASE`): it empties it.
- CI's lowest jobs test the real floors, Laravel 12.8 and 13.0.

## [1.0.0] - 2026-12-16

First release: rennokki/laravel-eloquent-query-cache's API, for Laravel 12.8+ and 13 on PHP 8.3+.

### Added

- rennokki/laravel-eloquent-query-cache's API, with the same names and arguments: the `QueryCacheable` trait and its properties (`$cacheFor`, `$cacheTags`, `$cachePrefix`, `$cacheDriver`, `$cacheUsePlainKey`, `$flushCacheOnUpdate`) and `…Value()` methods; the query methods `cacheFor()`, `cacheForever()`, `dontCache()`, `doNotCache()`, `cacheTags()`, `appendCacheTags()`, `cacheBaseTags()`, `cachePrefix()`, `cacheDriver()`, `withPlainKey()`, `flushQueryCache()` and `flushQueryCacheWithTag()`; `getCacheTagsToInvalidateOnUpdate()`, `getFlushQueryCacheObserver()` and `FlushQueryCacheObserver`, relationship events included.
- Its class names keep working: `Rennokki\QueryCache\Traits\QueryCacheable`, `QueryCacheModule`, `Query\Builder`, `FlushQueryCacheObserver` and `Contracts\QueryCacheModuleInterface` answer as this package's classes. `php artisan query-cache:migrate` rewrites them, and points out the settings whose behaviour changed.
- Invalidation by tag on every cache store. Stores without tags (file, database, DynamoDB) keep a version per tag in the key, so a flush drops those results and nothing else.
- Writes through the query builder flush models that have `$flushCacheOnUpdate`: `update()`, `insert()`, `insertOrIgnore()`, `insertGetId()`, `insertUsing()`, `insertOrIgnoreUsing()`, `upsert()`, `updateFrom()`, `increment()`, `decrement()`, `delete()`, `truncate()`, and pivot writes without a custom pivot class.
- Queries that read other models through `whereHas()`, `withCount()`, subqueries, joins on subqueries and unions carry those models' tags, so they're flushed when either changes.
- `pluck()` and `exists()` are cached.
- `QueryCache::flush()`, to flush tags from anywhere, on any store.
- `php artisan query-cache:flush`, by model or `--tag`.
- A config file: `enabled` (`QUERY_CACHE_ENABLED`), `store` (`QUERY_CACHE_STORE`) and `prefix` (`QUERY_CACHE_PREFIX`).
- Guidelines for Laravel Boost.

### Changed, from rennokki/laravel-eloquent-query-cache

- Models with `$flushCacheOnUpdate` boot on Laravel 13. The observer is registered once the model has booted, not while it boots.
- Results are stored as arrays, not serialized objects, so they read back under Laravel 13's `'serializable_classes' => false`.
- Flushing on a store without tags no longer empties the whole store.
- Rows read inside a database transaction aren't stored, and flushes inside one run again after the commit. Tests' wrapping transactions (`DatabaseTransactions`, `RefreshDatabase`) don't count.
- Locking reads (`lockForUpdate()`, `sharedLock()`) are never cached, whatever order `cacheFor()` comes in.
- `cacheFor(0)` doesn't cache. It cached forever; `cacheForever()` and negative numbers still do.
- `$cacheUsePlainKey = false` hashes keys. Having the property used to be enough for plain keys.
- Cache keys include the database name, so tenants that switch databases on one connection don't share results.
- `Model::flushQueryCache()` and `Model::flushQueryCacheWithTag()` return `true`, not a query builder.
- Laravel 12.8 or later, and PHP 8.3 or later, are required.

[Unreleased]: https://github.com/Ruvelo/laravel-query-cache/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/Ruvelo/laravel-query-cache/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/Ruvelo/laravel-query-cache/releases/tag/v1.0.0
