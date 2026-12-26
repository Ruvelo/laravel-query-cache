<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Ruvelo\QueryCache\Query\Builder;

/**
 * Pivot writes through a custom pivot class (->using(...)) save and delete
 * the pivot model itself, through its own builder, so they don't pass the
 * flushing builder plain pivot writes go through. This flushes both sides
 * of the relation, when they flush on writes, as such a pivot is saved or
 * deleted. One wildcard listener, registered by the service provider.
 *
 * @internal
 */
final class PivotWrites
{
    public static function listen(): void
    {
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], static function (string $event, array $payload): void {
            $pivot = $payload[0] ?? null;

            // A pivot model (AsPivot) knows both sides; every other model returns here.
            if (! $pivot instanceof Model || ! property_exists($pivot, 'pivotParent')) {
                return;
            }

            foreach ([$pivot->pivotParent, $pivot->pivotRelated ?? null] as $model) {
                if ($model instanceof Model && method_exists($model, 'queryCacheFlushesOnWrite') && $model->queryCacheFlushesOnWrite()) {
                    $query = $model->newQueryWithoutScopes()->getQuery();

                    if ($query instanceof Builder) {
                        $query->flushQueryCache();
                    }
                }
            }
        });
    }
}
