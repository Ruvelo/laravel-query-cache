<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Rennokki\QueryCache\Traits\QueryCacheable;

/**
 * Written for rennokki/laravel-eloquent-query-cache, untouched.
 */
class LegacyNote extends Model
{
    use QueryCacheable;

    /** @var bool */
    protected static $flushCacheOnUpdate = true;

    protected $table = 'notes';

    protected $guarded = [];

    protected $cacheUsePlainKey = true;

    protected function cacheForValue()
    {
        return 3600;
    }
}
