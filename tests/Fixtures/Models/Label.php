<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Label extends Model
{
    use QueryCacheable;

    /** @var bool */
    protected static $flushCacheOnUpdate = true;

    protected $guarded = [];
}
