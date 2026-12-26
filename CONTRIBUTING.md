# Contributing to Laravel Query Cache

Thanks for helping! Bug reports, docs fixes and features are all welcome.

## Before you start

- **Stale or wrong results:** [open an issue](https://github.com/Ruvelo/laravel-query-cache/issues/new) with the query, the write that should have flushed it, your cache store, and your Laravel version.
- **Features:** open an issue first if it's more than a small change, so we can agree on the shape before you spend time on it.
- **Security issues:** don't open an issue. See [SECURITY.md](https://github.com/Ruvelo/.github/blob/main/SECURITY.md).

## Setup

You need PHP 8.3+ and Composer. Redis is optional: set `REDIS_HOST` (and `REDIS_PORT` if it isn't 6379) and the suite runs against it too, on database 15 (`REDIS_TEST_DATABASE` to change it), **which it empties**. Point it at a Redis nothing else uses. Without `REDIS_HOST`, those tests are skipped.

```bash
git clone https://github.com/<you>/laravel-query-cache && cd laravel-query-cache
composer install
composer check
```

`composer check` runs exactly what CI runs:

| Command | What it does |
|---|---|
| `composer test` | PHPUnit, through Orchestra Testbench |
| `composer lint` | Code style check (Laravel Pint) |
| `composer format` | Fix code style |
| `composer analyse` | Static analysis (PHPStan level 8 with Larastan) |

## Making a change

1. Branch from `main`.
2. Write a test that fails without your change. Behaviour that depends on the cache store goes in `tests/Feature/CachingScenarios.php`, which runs on the array, file, database and Redis stores.
3. Keep rennokki/laravel-eloquent-query-cache's API working: its properties, methods and class names are what apps moving over rely on. If a change alters what gets cached or flushed, add it to the table in the README and to the migration's notes.
4. Run `composer format` and `composer check`.
5. Add a line under **Unreleased** in [CHANGELOG.md](CHANGELOG.md).
6. Open the pull request.

## Where things live

| Path | What |
|---|---|
| `src/Traits/QueryCacheable.php` | The model trait: settings, the observer, flushing |
| `src/Traits/QueryCacheModule.php` | The query methods, keys, tags and the read path |
| `src/Query/Builder.php` | What's cached, and the writes that flush |
| `src/FlushQueryCacheObserver.php` | Flushes on model and pivot events |
| `src/QueryCache.php`, `src/Support/TagVersions.php` | Flushing by tag on any store |
| `src/Support/Packer.php` | How results are stored |
| `src/LegacyAliases.php` | rennokki/laravel-eloquent-query-cache's class names |
| `src/Migration/` | `php artisan query-cache:migrate` |
