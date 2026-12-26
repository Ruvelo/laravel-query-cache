<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\Traits\QueryCacheable;

/** $flushCacheOnUpdate declared without `static`: an easy slip. */
class InstanceFlagPost extends Model
{
    use QueryCacheable;

    /** @var bool */
    protected $flushCacheOnUpdate = true;

    protected $table = 'posts';

    protected $guarded = [];
}
