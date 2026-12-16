<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

use Chelout\RelationshipEvents\Concerns\HasBelongsToManyEvents;
use Chelout\RelationshipEvents\Traits\HasRelationshipObservables;

/**
 * Tags its label queries per post, and flushes them on attach and detach
 * through chelout/laravel-relationship-events, as the old package's docs had it.
 */
class EventedPost extends Post
{
    use HasBelongsToManyEvents;
    use HasRelationshipObservables;

    public function getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array
    {
        if ($relation === 'labels') {
            return ["post:{$this->getKey()}:labels"];
        }

        return $this->getCacheBaseTags();
    }
}
