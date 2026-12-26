<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/** A custom pivot class: its writes skip the flushing builder. */
class LabelPivot extends Pivot
{
    protected $table = 'label_post';
}
