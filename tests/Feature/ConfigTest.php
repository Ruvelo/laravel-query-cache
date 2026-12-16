<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Ruvelo\QueryCache\QueryCache;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Note;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;

final class ConfigTest extends TestCase
{
    public function test_disabled_skips_the_cache_and_keeps_flushing(): void
    {
        Post::create(['title' => 'A']);
        Post::cacheFor(60)->get();

        config(['query-cache.enabled' => false]);

        $this->assertFalse(QueryCache::enabled());
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->get()));
        $this->assertSame(1, $this->countQueries(fn () => Note::all()));

        Post::create(['title' => 'B']);

        config(['query-cache.enabled' => true]);

        $this->assertCount(2, Post::cacheFor(60)->get());
    }

    public function test_the_store_setting(): void
    {
        config(['query-cache.store' => 'file']);
        Post::create(['title' => 'A']);

        $this->assertSame(Cache::store('file'), Post::cacheFor(60)->getQuery()->getCacheDriver());
        $this->assertSame(Cache::store('array'), Post::cacheFor(60)->cacheDriver('array')->getQuery()->getCacheDriver());

        Post::cacheFor(60)->get();
        Cache::store('array')->clear();

        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor(60)->get()));
    }

    public function test_the_config_file_is_published(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'query-cache-config', '--force' => true])->assertSuccessful();

        $this->assertFileExists(config_path('query-cache.php'));
        $this->assertSame(['enabled', 'store', 'prefix'], array_keys(require config_path('query-cache.php')));

        unlink(config_path('query-cache.php'));
    }

    public function test_models_cache_without_the_service_provider(): void
    {
        $this->app['config']->offsetUnset('query-cache');

        $this->assertTrue(QueryCache::enabled());
        $this->assertSame('leqc', QueryCache::prefix());

        Post::create(['title' => 'A']);
        Post::cacheFor(60)->get();
        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor(60)->get()));
    }
}
