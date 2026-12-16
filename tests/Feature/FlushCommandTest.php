<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Ruvelo\QueryCache\Tests\Fixtures\Models\Comment;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Note;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;

final class FlushCommandTest extends TestCase
{
    protected string $store = 'file';

    public function test_it_flushes_models(): void
    {
        Post::create(['title' => 'A']);
        Comment::create(['post_id' => 1, 'body' => 'Hi']);
        Post::cacheFor(60)->get();
        Comment::cacheFor(60)->get();

        $this->artisan('query-cache:flush', ['models' => [Post::class]])
            ->expectsOutputToContain('Flushed the cached queries of ['.Post::class.']')
            ->assertSuccessful();

        $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->get()));
        $this->assertSame(0, $this->countQueries(fn () => Comment::cacheFor(60)->get()));
    }

    public function test_it_flushes_tags(): void
    {
        Note::create(['body' => 'A']);
        Note::cacheTags(['featured'])->get();
        Note::cacheTags(['other'])->get();

        $this->artisan('query-cache:flush --tag=featured')
            ->expectsOutputToContain('Flushed the cached queries tagged [featured]')
            ->assertSuccessful();

        $this->assertSame(1, $this->countQueries(fn () => Note::cacheTags(['featured'])->get()));
        $this->assertSame(0, $this->countQueries(fn () => Note::cacheTags(['other'])->get()));
    }

    public function test_it_needs_something_to_flush(): void
    {
        $this->artisan('query-cache:flush')
            ->expectsOutputToContain('Name a model, or a tag with --tag.')
            ->assertFailed();

        $this->artisan('query-cache:flush', ['models' => ['Nope']])
            ->expectsOutputToContain('No model [Nope] that uses QueryCacheable.')
            ->assertFailed();
    }
}
