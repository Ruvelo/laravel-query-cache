<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\Traits\QueryCacheable;

/**
 * Cached for an hour, every query, and never flushed on its own.
 */
class Note extends Model
{
    use QueryCacheable;

    /** @var int */
    public $cacheFor = 3600;

    protected $guarded = [];
}
