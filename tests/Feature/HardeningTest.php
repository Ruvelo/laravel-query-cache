<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ruvelo\QueryCache\Tests\Fixtures\Models\InstanceFlagPost;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Label;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;

/**
 * Writes that used to slip past the flush, and settings that used to
 * crash or silently not cache.
 */
class HardeningTest extends TestCase
{
    public function test_returning_inserts_flush(): void
    {
        if (! method_exists(Builder::class, 'insertReturning')) {
            $this->markTestSkipped('Laravel 13.x has insertReturning().');
        }

        Post::create(['title' => 'A']);
        $this->assertSame(1, Post::cacheFor(60)->count());

        Post::query()->insertReturning([['title' => 'B']], ['id']);
        $this->assertSame(2, Post::cacheFor(60)->count());

        Post::query()->insertOrIgnoreReturning([['title' => 'C']], ['id']);
        $this->assertSame(3, Post::cacheFor(60)->count());
    }

    public function test_pivot_writes_through_a_custom_pivot_class_flush_both_sides(): void
    {
        $post = Post::create(['title' => 'A']);
        $label = Label::create(['name' => 'php']);

        $this->assertSame(0, Post::cacheFor(60)->withCount('labelsUsing')->first()?->labels_using_count);
        $this->assertSame(0, $post->labelsUsing()->cacheFor(60)->count());

        $post->labelsUsing()->attach($label);
        $this->assertSame(1, Post::cacheFor(60)->withCount('labelsUsing')->first()?->labels_using_count);
        $this->assertSame(1, $post->labelsUsing()->cacheFor(60)->count());

        $post->labelsUsing()->updateExistingPivot($label->id, ['pinned' => true]);
        $this->assertSame(1, (int) $post->labelsUsing()->cacheFor(60)->first()?->pivot?->pinned);

        $post->labelsUsing()->detach($label);
        $this->assertSame(0, $post->labelsUsing()->cacheFor(60)->count());
    }

    public function test_a_write_on_another_connection_flushes_again_when_that_one_commits(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'qc');
        config(['database.connections.other' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Schema::connection('other')->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->nullable();
            $table->string('title');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        try {
            $post = Post::on('other')->create(['title' => 'Old']);
            $this->assertSame('Old', Post::on('other')->cacheFor(60)->first()?->title);

            DB::connection('other')->transaction(function () use ($post): void {
                $post->update(['title' => 'New']);

                // Another request caches the row as committed so far.
                $query = Post::on('other')->cacheFor(60)->toBase();
                $query->columns = ['*'];
                $query->getCache()->put($query->getCacheKey(), ['query-cache:rows' => ['a' => [['o' => ['id' => $post->id, 'title' => 'Old']]]]], 60);
            });

            $this->assertSame('New', Post::on('other')->cacheFor(60)->get()->first()?->title);
        } finally {
            DB::purge('other');
            @unlink((string) $file);
        }
    }

    public function test_after_a_rollback_the_next_transaction_still_flushes_on_commit(): void
    {
        $post = Post::create(['title' => 'Old']);

        try {
            DB::transaction(function () use ($post): void {
                $post->update(['title' => 'Discarded']);
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }

        DB::transaction(function () use ($post): void {
            $post->refresh()->update(['title' => 'New']);
            $query = Post::cacheFor(60)->toBase();
            $query->columns = ['*'];
            $query->getCache()->put($query->getCacheKey(), ['query-cache:rows' => ['a' => [['o' => ['id' => $post->id, 'title' => 'Old']]]]], 60);
        });

        $this->assertSame('New', Post::cacheFor(60)->get()->first()?->title);
    }

    public function test_a_flag_declared_without_static_works(): void
    {
        InstanceFlagPost::create(['title' => 'A']);
        $this->assertSame(1, InstanceFlagPost::cacheFor(60)->count());

        InstanceFlagPost::query()->update(['title' => 'B']);
        $this->assertSame('B', InstanceFlagPost::cacheFor(60)->first()?->title);
    }

    public function test_a_cache_time_read_from_config_as_a_string_caches(): void
    {
        Post::create(['title' => 'A']);

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor('3600')->get())); // @phpstan-ignore argument.type
        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor('3600')->get())); // @phpstan-ignore argument.type
    }
}
