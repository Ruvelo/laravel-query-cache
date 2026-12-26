<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Carbon\CarbonImmutable;
use DateInterval;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Author;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Comment;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Label;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Note;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\Fixtures\Models\TrackedPost;
use Ruvelo\QueryCache\Tests\TestCase;

/**
 * What the package does, run once per cache store: see the classes
 * extending this one.
 */
abstract class CachingScenarios extends TestCase
{
    // Reading

    public function test_get_is_served_from_the_cache_the_second_time(): void
    {
        Post::create(['title' => 'First']);

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->get()));
        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor(60)->get()));

        $this->sneakyUpdate('posts', ['title' => 'Changed behind its back']);

        $this->assertSame('First', Post::cacheFor(60)->get()->first()?->title);
        $this->assertSame('Changed behind its back', Post::query()->get()->first()?->title);
    }

    public function test_results_come_back_as_models_with_their_types(): void
    {
        $post = Post::create(['title' => 'Typed', 'views' => 7]);

        Post::cacheFor(60)->get();
        $cached = Post::cacheFor(60)->get();

        $this->assertInstanceOf(Post::class, $cached->first());
        $this->assertTrue($cached->first()->exists);
        $this->assertSame($post->id, $cached->first()->id);
        $this->assertSame(7, (int) $cached->first()->views);
        $this->assertEquals($post->created_at, $cached->first()->created_at);
    }

    public function test_every_read_method_is_cached(): void
    {
        Post::create(['title' => 'A', 'views' => 3]);
        Post::create(['title' => 'B', 'views' => 5]);

        $reads = [
            'first' => fn () => Post::cacheFor(60)->first()?->title,
            'find' => fn () => Post::cacheFor(60)->find(1)?->title,
            'pluck' => fn () => Post::cacheFor(60)->orderBy('id')->pluck('title', 'id')->all(),
            'value' => fn () => Post::cacheFor(60)->where('id', 2)->value('title'),
            'count' => fn () => Post::cacheFor(60)->count(),
            'sum' => fn () => (int) Post::cacheFor(60)->sum('views'),
            'max' => fn () => (int) Post::cacheFor(60)->max('views'),
            'exists' => fn () => Post::cacheFor(60)->where('title', 'B')->exists(),
            'doesntExist' => fn () => Post::cacheFor(60)->where('title', 'Z')->doesntExist(),
            'paginate' => fn () => Post::cacheFor(60)->paginate(1)->total(),
            'simplePaginate' => fn () => Post::cacheFor(60)->simplePaginate(1)->hasMorePages(),
            'chunk' => function () {
                $titles = [];
                Post::cacheFor(60)->orderBy('id')->chunk(1, function ($posts) use (&$titles) {
                    $titles[] = $posts->first()->title;
                });

                return $titles;
            },
        ];

        foreach ($reads as $name => $read) {
            $first = $read();
            $this->assertSame(0, $this->countQueries(function () use ($read, $first, $name) {
                $this->assertEquals($first, $read(), "{$name} answers the same from the cache");
            }), "{$name} is served from the cache");
        }
    }

    public function test_after_query_callbacks_run_on_cached_results_too(): void
    {
        Post::create(['title' => 'Hello']);

        $read = fn () => Post::cacheFor(60)->toBase()
            ->afterQuery(fn ($rows) => $rows->map(fn ($row) => strtoupper($row->title)))
            ->get()
            ->all();

        $this->assertSame(['HELLO'], $read());
        $this->assertSame(0, $this->countQueries(fn () => $this->assertSame(['HELLO'], $read())));
    }

    public function test_eager_loads_use_the_related_models_settings(): void
    {
        $author = Author::create(['name' => 'Ada']);
        Post::create(['title' => 'One', 'author_id' => $author->id]);

        Post::cacheFor(60)->with('author')->get();

        // The posts come from the cache; the author query is Author's own,
        // and Author caches nothing by default.
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->with('author')->get()));
    }

    public function test_queries_without_cache_for_go_to_the_database(): void
    {
        Post::create(['title' => 'A']);

        Post::query()->get();
        $this->assertSame(1, $this->countQueries(fn () => Post::query()->get()));
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->dontCache()->get()));
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->doNotCache()->get()));
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(null)->get()));
    }

    public function test_a_model_can_cache_every_query(): void
    {
        Note::create(['body' => 'Remember me']);

        Note::all();
        $this->assertSame(0, $this->countQueries(fn () => Note::all()));
        $this->assertSame(1, $this->countQueries(fn () => Note::dontCache()->get()));
    }

    public function test_a_builder_caches_again_after_its_first_read(): void
    {
        Post::create(['title' => 'A']);
        $query = Post::cacheFor(60)->where('id', 1);

        $query->get();

        // The old package turned the cache off on a builder once it had read
        // through it.
        $this->assertSame(0, $this->countQueries(fn () => $query->get()));
    }

    // How long

    public function test_cache_times_in_every_form_laravel_takes(): void
    {
        Post::create(['title' => 'A']);

        foreach ([60, now()->addMinute(), CarbonImmutable::now()->addMinute(), new DateInterval('PT1M'), -1] as $index => $time) {
            $read = fn () => Post::cacheFor($time)->where('id', '>', $index)->get();
            $read();
            $this->assertSame(0, $this->countQueries($read), 'Cached for '.get_debug_type($time));
        }

        Post::cacheForever()->where('title', 'A')->get();
        $this->assertSame(0, $this->countQueries(fn () => Post::cacheForever()->where('title', 'A')->get()));
    }

    public function test_zero_and_past_times_skip_the_cache(): void
    {
        Post::create(['title' => 'A']);

        Post::cacheFor(0)->get();
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(0)->get()));

        Post::cacheFor(now()->subMinute())->get();
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(now()->subMinute())->get()));
    }

    // What never comes from the cache

    public function test_locking_reads_are_never_cached(): void
    {
        Post::create(['title' => 'A']);

        Post::cacheFor(60)->lockForUpdate()->get();
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->lockForUpdate()->get()));
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->sharedLock()->get()));

        // cacheFor() after the lock turns the cache back on: the lock still wins.
        Post::query()->lockForUpdate()->cacheFor(60)->get();
        $this->assertSame(1, $this->countQueries(fn () => Post::query()->lockForUpdate()->cacheFor(60)->get()));

        // Not even from what a plain read cached (same SQL where the
        // database has no lock clause, as SQLite).
        Post::cacheFor(60)->get();
        DB::transaction(function () {
            $this->assertSame(1, $this->countQueries(fn () => Post::query()->lockForUpdate()->cacheFor(60)->get()));
        });

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->useWritePdo()->get()));
    }

    public function test_reads_inside_a_transaction_are_not_stored(): void
    {
        Post::create(['title' => 'Before']);

        DB::beginTransaction();
        Post::query()->update(['title' => 'Uncommitted']);
        $this->assertSame('Uncommitted', Post::cacheFor(60)->first()?->title);
        DB::rollBack();

        $this->assertSame('Before', Post::cacheFor(60)->first()?->title);
    }

    public function test_a_transaction_flushes_again_when_it_commits(): void
    {
        $post = Post::create(['title' => 'Before']);
        Post::cacheFor(60)->get();

        DB::transaction(function () use ($post) {
            $post->update(['title' => 'After']);

            // Another request reads the committed row while this one is
            // still open, and caches it.
            $query = Post::cacheFor(60)->toBase();
            $query->columns = ['*'];
            $query->getCache()->put($query->getCacheKey(), ['query-cache:rows' => ['a' => [['o' => ['id' => $post->id, 'title' => 'Before']]]]], 60);
            $this->assertNotNull($query->getCache()->get($query->getCacheKey()), 'The stale entry is in place');

            // This transaction wrote: its own reads skip the cache until it ends.
            $this->assertSame('After', Post::cacheFor(60)->get()->first()?->title);
        });

        $this->assertSame('After', Post::cacheFor(60)->get()->first()?->title);
    }

    // Tags and flushing

    public function test_flushing_a_tag_flushes_only_what_has_it(): void
    {
        Post::create(['title' => 'A']);
        Cache::put('unrelated', 'still here', 60);

        Post::cacheFor(60)->cacheTags(['front'])->where('id', 1)->get();
        Post::cacheFor(60)->cacheTags(['archive'])->where('id', '>', 0)->get();

        Post::flushQueryCache(['front']);

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->cacheTags(['front'])->where('id', 1)->get()));
        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor(60)->cacheTags(['archive'])->where('id', '>', 0)->get()));

        // The old package flushed the whole store on stores without tags.
        $this->assertSame('still here', Cache::get('unrelated'));
    }

    public function test_flushing_the_base_tags_flushes_every_query_of_the_model(): void
    {
        Post::create(['title' => 'A']);
        Comment::create(['post_id' => 1, 'body' => 'Hi']);

        Post::cacheFor(60)->cacheTags(['front'])->get();
        Post::cacheFor(60)->where('id', 1)->get();
        Comment::cacheFor(60)->get();

        $this->assertTrue(Post::flushQueryCache());

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->cacheTags(['front'])->get()));
        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->where('id', 1)->get()));
        $this->assertSame(0, $this->countQueries(fn () => Comment::cacheFor(60)->get()));
    }

    public function test_flush_query_cache_with_tag(): void
    {
        Post::create(['title' => 'A']);
        Post::cacheFor(60)->cacheTags(['one', 'two'])->get();

        Post::flushQueryCacheWithTag('two');

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->cacheTags(['one', 'two'])->get()));
    }

    // Invalidation on writes

    public function test_saves_and_deletes_flush_the_model(): void
    {
        $post = Post::create(['title' => 'A']);

        $changes = [
            'create' => fn () => Post::create(['title' => 'B']),
            'update' => fn () => $post->update(['title' => 'A2']),
            'touch' => function () use ($post) {
                $this->travel(1)->minutes();
                $post->touch();
            },
            'increment' => fn () => $post->increment('views'),
            'delete' => fn () => $post->delete(),
            'restore' => fn () => $post->restore(),
            'forceDelete' => fn () => Post::find(2)?->forceDelete(),
        ];

        foreach ($changes as $name => $change) {
            Post::cacheFor(60)->withTrashed()->get();
            $change();
            $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->withTrashed()->get()), "{$name} flushes");
        }
    }

    public function test_writes_without_model_events_flush_the_model_too(): void
    {
        Post::create(['title' => 'A', 'views' => 1]);

        $writes = [
            'mass update' => fn () => Post::where('id', 1)->update(['title' => 'B']),
            'mass increment' => fn () => Post::where('id', 1)->increment('views'),
            'insert' => fn () => Post::insert(['title' => 'C']),
            'upsert' => fn () => Post::upsert([['id' => 1, 'title' => 'D']], ['id'], ['title']),
            'saveQuietly' => function () {
                $post = Post::findOrFail(1);
                $post->title = 'E';
                $post->saveQuietly();
            },
            'withoutEvents' => fn () => Post::withoutEvents(fn () => Post::findOrFail(1)->update(['title' => 'F'])),
            'mass soft delete' => fn () => Post::where('title', 'C')->delete(),
            'mass force delete' => fn () => Post::withTrashed()->where('title', 'C')->forceDelete(),
            'truncate' => fn () => Post::truncate(),
        ];

        foreach ($writes as $name => $write) {
            $before = Post::cacheFor(60)->withTrashed()->get()->toArray();
            $write();
            $after = null;
            $this->assertSame(1, $this->countQueries(function () use (&$after) {
                $after = Post::cacheFor(60)->withTrashed()->get()->toArray();
            }), "{$name} flushes");
            $this->assertNotEquals($before, $after, "{$name} shows");
        }
    }

    public function test_a_models_own_save_flushes_only_the_tags_it_chooses(): void
    {
        $first = TrackedPost::create(['title' => 'One']);
        $second = TrackedPost::create(['title' => 'Two']);

        TrackedPost::cacheFor(60)->cacheTags(["post:{$first->id}"])->whereKey($first->id)->get();
        TrackedPost::cacheFor(60)->cacheTags(["post:{$second->id}"])->whereKey($second->id)->get();

        $first->update(['title' => 'One, edited']);

        $this->assertSame(1, $this->countQueries(fn () => TrackedPost::cacheFor(60)->cacheTags(["post:{$first->id}"])->whereKey($first->id)->get()));
        $this->assertSame(0, $this->countQueries(fn () => TrackedPost::cacheFor(60)->cacheTags(["post:{$second->id}"])->whereKey($second->id)->get()));

        // A mass update can't know which posts changed: it flushes them all.
        TrackedPost::whereKey($second->id)->update(['title' => 'Two, edited']);

        $this->assertSame(1, $this->countQueries(fn () => TrackedPost::cacheFor(60)->cacheTags(["post:{$second->id}"])->whereKey($second->id)->get()));
    }

    public function test_models_without_flush_cache_on_update_keep_their_cache(): void
    {
        Note::create(['body' => 'A']);
        Note::all();

        Note::create(['body' => 'B']);
        Note::query()->update(['body' => 'C']);

        $this->assertCount(1, Note::all());
    }

    // Relations

    public function test_pivot_writes_flush_the_related_model(): void
    {
        $post = Post::create(['title' => 'A']);
        $label = Label::create(['name' => 'php']);

        $read = fn () => $post->labels()->cacheFor(60)->get()->pluck('name')->all();

        $this->assertSame([], $read());

        $post->labels()->attach($label);
        $this->assertSame(['php'], $read());

        $post->labels()->updateExistingPivot($label->id, ['pinned' => true]);
        $this->assertSame(1, (int) $post->labels()->cacheFor(60)->first()?->pivot?->pinned);

        $post->labels()->sync([]);
        $this->assertSame([], $read());
    }

    public function test_where_has_queries_are_flushed_by_the_related_model(): void
    {
        $post = Post::create(['title' => 'A']);

        $read = fn () => Post::cacheFor(60)->whereHas('comments')->count();
        $this->assertSame(0, $read());

        Comment::create(['post_id' => $post->id, 'body' => 'First!']);

        $this->assertSame(1, $read());
    }

    public function test_with_count_queries_are_flushed_by_the_related_model(): void
    {
        $post = Post::create(['title' => 'A']);

        $read = fn () => Post::cacheFor(60)->withCount('comments')->first()?->comments_count;
        $this->assertSame(0, $read());

        Comment::create(['post_id' => $post->id, 'body' => 'First!']);

        $this->assertSame(1, $read());
    }

    public function test_subqueries_and_unions_are_flushed_by_the_models_they_read(): void
    {
        $post = Post::create(['title' => 'A']);
        Post::create(['title' => 'B']);

        $commented = fn () => Post::cacheFor(60)->whereIn('id', Comment::select('post_id'))->pluck('title')->all();
        $both = fn () => Post::cacheFor(60)->where('title', 'zzz')
            ->union(Comment::select('id', 'body as title', 'post_id as author_id', 'post_id as views', 'created_at', 'updated_at', 'created_at as deleted_at'))
            ->get()->count();

        $this->assertSame([], $commented());
        $this->assertSame(0, $both());

        Comment::create(['post_id' => $post->id, 'body' => 'First!']);

        $this->assertSame(['A'], $commented());
        $this->assertSame(1, $both());
    }

    public function test_the_related_models_own_queries_stay_cached(): void
    {
        $post = Post::create(['title' => 'A']);
        Comment::create(['post_id' => $post->id, 'body' => 'Hi']);

        Comment::cacheFor(60)->get();
        Post::create(['title' => 'B']);

        $this->assertSame(0, $this->countQueries(fn () => Comment::cacheFor(60)->get()));
    }
}
