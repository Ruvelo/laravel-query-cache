<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\FlushQueryCacheObserver;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;
use Ruvelo\QueryCache\Traits\QueryCacheable;

final class BootTest extends TestCase
{
    public function test_models_that_flush_on_update_boot(): void
    {
        // rennokki/laravel-eloquent-query-cache threw a LogicException here on
        // Laravel 13: observe() ran while the model was booting.
        $post = new Post(['title' => 'A']);

        $this->assertTrue(Post::getEventDispatcher()->hasListeners('eloquent.updated: '.Post::class));
        $this->assertSame('A', $post->title);
    }

    public function test_a_custom_observer(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected static $flushCacheOnUpdate = true;

            protected $table = 'notes';

            protected $guarded = [];

            protected static function getFlushQueryCacheObserver()
            {
                return CountingObserver::class;
            }
        };

        CountingObserver::$created = 0;
        $model->newQuery()->create(['body' => 'x']);

        $this->assertSame(1, CountingObserver::$created);
    }

    public function test_a_model_without_tags_cannot_flush_on_update(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected static $flushCacheOnUpdate = true;

            protected $table = 'notes';

            protected $guarded = [];

            protected function getCacheBaseTags(): array
            {
                return [];
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('needs at least one tag');

        $model->newQuery()->create(['body' => 'x']);
    }
}

class CountingObserver extends FlushQueryCacheObserver
{
    public static int $created = 0;

    public function created(Model $model)
    {
        self::$created++;

        parent::created($model);
    }
}
