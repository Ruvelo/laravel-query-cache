<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Support;

use Illuminate\Support\Collection;
use stdClass;

/**
 * Turns query results into plain arrays for the cache, and back.
 *
 * Laravel 13's cache unserializes no PHP classes by default
 * ('serializable_classes' => false in config/cache.php), not even
 * stdClass: a cached Collection of rows comes back as an incomplete object.
 * Packed results hold nothing but arrays and scalars, so they read back
 * whatever that setting says.
 *
 * Each array and object is tagged with what it was, so a row (stdClass),
 * an array and a Collection come back as the same thing.
 *
 * @internal
 */
final class Packer
{
    private const ARRAY = 'a';

    private const OBJECT = 'o';

    private const COLLECTION = 'c';

    /**
     * Whether a value can be packed: scalars, null, arrays, stdClass and
     * Collections of those.
     */
    public static function packable(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return true;
        }

        if ($value instanceof Collection) {
            $value = $value->all();
        } elseif ($value instanceof stdClass) {
            $value = get_object_vars($value);
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! self::packable($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pack a value packable() accepts.
     */
    public static function pack(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Collection => [self::COLLECTION => array_map(self::pack(...), $value->all())],
            $value instanceof stdClass => [self::OBJECT => array_map(self::pack(...), get_object_vars($value))],
            is_array($value) => [self::ARRAY => array_map(self::pack(...), $value)],
            default => $value,
        };
    }

    /**
     * Turn a packed value back into what was packed.
     */
    public static function unpack(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $type = array_key_first($value);
        $items = array_map(self::unpack(...), (array) $value[$type]);

        return match ($type) {
            self::COLLECTION => new Collection($items),
            self::OBJECT => (object) $items,
            default => $items,
        };
    }
}
