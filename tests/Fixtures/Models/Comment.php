<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Comment extends Model
{
    use QueryCacheable;

    /** @var bool */
    protected static $flushCacheOnUpdate = true;

    protected $guarded = [];

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
