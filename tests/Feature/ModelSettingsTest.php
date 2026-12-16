<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Ruvelo\QueryCache\Tests\TestCase;
use Ruvelo\QueryCache\Traits\QueryCacheable;

final class ModelSettingsTest extends TestCase
{
    public function test_properties(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected $table = 'notes';

            public $cacheFor = 120;

            public $cacheTags = ['notes'];

            public $cachePrefix = 'n';

            public $cacheDriver = 'file';

            protected $cacheUsePlainKey = true;
        };

        $query = $model->newQuery()->getQuery();

        $this->assertSame(120, $query->getCacheFor());
        $this->assertSame(['notes'], $query->getCacheTags());
        $this->assertSame('n', $query->getCachePrefix());
        $this->assertSame(Cache::store('file'), $query->getCacheDriver());
        $this->assertTrue($query->shouldUsePlainKey());
        $this->assertFalse($query->shouldAvoidCache());
    }

    public function test_value_methods_get_the_builder(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected $table = 'notes';

            public $seen;

            protected function cacheForValue($builder)
            {
                $this->seen = $builder;

                return now()->addMinutes(5);
            }

            protected function cacheTagsValue()
            {
                return ['computed'];
            }

            protected function cachePrefixValue()
            {
                return 'p';
            }

            protected function cacheDriverValue()
            {
                return 'file';
            }

            protected function cacheUsePlainKeyValue()
            {
                return true;
            }
        };

        $query = $model->newQuery()->getQuery();

        $this->assertSame($query, $model->seen);
        $this->assertEquals(now()->addMinutes(5)->startOfSecond(), $query->getCacheFor()->startOfSecond());
        $this->assertSame(['computed'], $query->getCacheTags());
        $this->assertSame('p', $query->getCachePrefix());
        $this->assertSame(Cache::store('file'), $query->getCacheDriver());
        $this->assertTrue($query->shouldUsePlainKey());
    }

    public function test_plain_keys_follow_the_propertys_value(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected $table = 'notes';

            // The old package kept keys plain whenever this existed.
            protected $cacheUsePlainKey = false;
        };

        $this->assertFalse($model->newQuery()->getQuery()->shouldUsePlainKey());
    }

    public function test_custom_base_tags(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected $table = 'notes';

            protected function getCacheBaseTags(): array
            {
                return ['everything', 'notes'];
            }
        };

        $this->assertSame(['everything', 'notes'], $model->newQuery()->getQuery()->getCacheBaseTags());
    }

    public function test_the_model_store_caches_and_flushes_there(): void
    {
        $model = new class extends Model
        {
            use QueryCacheable;

            protected $table = 'notes';

            protected $guarded = [];

            public $cacheFor = 60;

            public $cacheDriver = 'file';
        };

        $model->newQuery()->insert(['body' => 'A']);
        $model->newQuery()->get();

        $this->assertSame(0, $this->countQueries(fn () => $model->newQuery()->get()));

        $model::flushQueryCache();

        $this->assertSame(1, $this->countQueries(fn () => $model->newQuery()->get()));
    }
}
