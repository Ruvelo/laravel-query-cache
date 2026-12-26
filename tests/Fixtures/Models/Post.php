<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Ruvelo\QueryCache\Traits\QueryCacheable;

class Post extends Model
{
    use QueryCacheable;
    use SoftDeletes;

    /** @var bool */
    protected static $flushCacheOnUpdate = true;

    protected $table = 'posts';

    protected $guarded = [];

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }

    /** @return BelongsToMany<Label, $this> */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'label_post', 'post_id', 'label_id')->withPivot('pinned');
    }

    /** @return BelongsToMany<Label, $this, LabelPivot> */
    public function labelsUsing(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'label_post', 'post_id', 'label_id')->using(LabelPivot::class)->withPivot('pinned');
    }
}
