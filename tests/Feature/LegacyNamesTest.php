<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Rennokki\QueryCache\Contracts\QueryCacheModuleInterface as LegacyInterface;
use Rennokki\QueryCache\FlushQueryCacheObserver as LegacyObserver;
use Rennokki\QueryCache\Query\Builder as LegacyBuilder;
use Rennokki\QueryCache\Traits\QueryCacheable as LegacyTrait;
use Ruvelo\QueryCache\Contracts\QueryCacheModuleInterface;
use Ruvelo\QueryCache\FlushQueryCacheObserver;
use Ruvelo\QueryCache\LegacyAliases;
use Ruvelo\QueryCache\Query\Builder;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Author;
use Ruvelo\QueryCache\Tests\Fixtures\Models\LegacyNote;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;
use Ruvelo\QueryCache\Traits\QueryCacheable;

final class LegacyNamesTest extends TestCase
{
    public function test_the_old_names_are_this_packages_classes(): void
    {
        $this->assertSame(Builder::class, (new \ReflectionClass(LegacyBuilder::class))->getName());
        $this->assertSame(FlushQueryCacheObserver::class, (new \ReflectionClass(LegacyObserver::class))->getName());
        $this->assertSame(QueryCacheModuleInterface::class, (new \ReflectionClass(LegacyInterface::class))->getName());
        $this->assertSame(QueryCacheable::class, (new \ReflectionClass(LegacyTrait::class))->getName());
        $this->assertTrue(trait_exists('Rennokki\QueryCache\Traits\QueryCacheModule'));
        $this->assertTrue(class_exists('rennokki\querycache\query\builder'));

        foreach (LegacyAliases::names() as $name) {
            $this->assertTrue(class_exists($name) || trait_exists($name) || interface_exists($name), $name);
        }
    }

    public function test_a_model_written_for_the_old_package_runs_unchanged(): void
    {
        LegacyNote::create(['body' => 'Old']);

        $this->assertInstanceOf(LegacyBuilder::class, LegacyNote::query()->getQuery());
        $this->assertContains(QueryCacheable::class, class_uses_recursive(LegacyNote::class));

        // cacheForValue() caches every query for an hour.
        LegacyNote::all();
        $this->assertSame(0, $this->countQueries(fn () => LegacyNote::all()));

        // $flushCacheOnUpdate flushes on save.
        LegacyNote::create(['body' => 'New']);
        $this->assertCount(2, LegacyNote::all());
    }

    public function test_the_old_packages_documented_calls(): void
    {
        $author = Author::create(['name' => 'Ada']);
        Post::create(['title' => 'Topic 1, part 1', 'author_id' => $author->id]);

        $query = Author::cacheFor(now()->addHours(1))
            ->withCount([
                'posts' => function ($query) {
                    $query->appendCacheTags(['posts'])->where('title', 'like', '%topic 1%');
                },
            ])
            ->appendCacheTags(['user']);

        $this->assertSame(['posts', 'user'], $query->getQuery()->getCacheTags());
        $this->assertSame([Author::class], Author::getCacheBaseTags());
        $this->assertSame(1, $query->first()?->posts_count);

        $multiple = Post::cacheFor(60)->appendCacheTags(['test'])->appendCacheTags(['test2']);
        $this->assertSame(['test', 'test2'], $multiple->getQuery()->getCacheTags());
        $this->assertSame(['test', Post::class], $multiple->cacheTags(['test'])->getQuery()->getAllCacheTags());
    }

    public function test_get_from_query_cache_leaves_the_builder_caching(): void
    {
        Post::create(['title' => 'A']);
        $query = Post::cacheFor(60)->toBase();

        $this->assertCount(1, $query->getFromQueryCache('get'));
        $this->assertSame(0, $this->countQueries(fn () => $this->assertCount(1, $query->getFromQueryCache('get'))));

        // The old package turned the cache off on the builder from then on.
        $query->get();
        $this->assertSame(0, $this->countQueries(fn () => $query->get()));
    }

    public function test_tags_are_the_stores_own_where_it_has_them(): void
    {
        Post::create(['title' => 'A']);
        $query = Post::cacheFor(60)->cacheTags(['front'])->toBase();
        $query->columns = ['*'];
        $key = $query->getCacheKey();

        Post::cacheFor(60)->cacheTags(['front'])->get();
        $this->assertNotNull(Cache::tags(['front', Post::class])->get($key));

        // Code flushing the store's tags directly still reaches the results.
        Cache::tags('front')->flush();
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->cacheTags(['front'])->get()));
    }

    public function test_an_observer_extending_the_old_one_still_loads(): void
    {
        $observer = new class extends LegacyObserver
        {
            public $created = 0;

            public function created(Model $model)
            {
                $this->created++;
                parent::created($model);
            }
        };

        $observer->created(new Post(['title' => 'x']));

        $this->assertSame(1, $observer->created);
    }
}
