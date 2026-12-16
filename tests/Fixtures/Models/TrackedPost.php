<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Fixtures\Models;

/**
 * A post that flushes only its own tag when saved, not every post query.
 */
class TrackedPost extends Post
{
    public function getCacheTagsToInvalidateOnUpdate($relation = null, $pivotedModels = null): array
    {
        return ["post:{$this->getKey()}"];
    }
}
