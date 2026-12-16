<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Author extends Model
{
    use QueryCacheable;

    /** @var bool */
    protected static $flushCacheOnUpdate = true;

    protected $guarded = [];

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
