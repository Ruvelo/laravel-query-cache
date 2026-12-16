<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Ruvelo\QueryCache\Tests\Fixtures\Models\EventedPost;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Label;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Note;
use Ruvelo\QueryCache\Tests\TestCase;

/**
 * With chelout/laravel-relationship-events, attach and detach reach the
 * observer, which asks the model which tags to flush.
 */
final class PivotEventsTest extends TestCase
{
    public function test_attach_and_detach_flush_the_tags_the_model_gives(): void
    {
        $post = EventedPost::create(['title' => 'A']);
        $label = Label::create(['name' => 'php']);
        Note::create(['body' => 'Tagged with the post\'s labels']);

        // Any query tagged with the post's label tag: here one of a model
        // that never flushes on its own.
        $read = fn () => Note::cacheTags(["post:{$post->id}:labels"])->get();
        $read();

        $post->labels()->attach($label);
        $this->assertSame(1, $this->countQueries($read));

        $post->labels()->detach($label);
        $this->assertSame(1, $this->countQueries($read));
        $this->assertSame(0, $this->countQueries($read));
    }
}
