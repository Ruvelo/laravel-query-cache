<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Support;

use Illuminate\Contracts\Cache\Repository;

/**
 * Cache tags for stores that have none: database, file, DynamoDB.
 *
 * Each tag has a version, a random string kept in the store. A cached
 * query's key includes the versions of its tags, so flushing a tag (giving
 * it a new version) makes every key that had it point somewhere empty. The
 * old entries stay until they expire, but nothing reads them again.
 *
 * rennokki/laravel-eloquent-query-cache flushed the whole store there
 * instead, every other key included.
 *
 * @internal
 */
final class TagVersions
{
    public function __construct(
        private readonly Repository $cache,
        private readonly string $prefix,
    ) {}

    /**
     * The current version of each tag, creating the missing ones.
     *
     * @param  list<string>  $tags
     * @return array<string, string> Tag => version
     */
    public function of(array $tags): array
    {
        if ($tags === []) {
            return [];
        }

        $keys = array_map($this->key(...), $tags);
        $stored = $this->cache->many($keys);
        $versions = [];

        foreach ($tags as $index => $tag) {
            $version = $stored[$keys[$index]] ?? null;

            if (! is_string($version) || $version === '') {
                $version = self::fresh();
                $this->cache->forever($keys[$index], $version);
            }

            $versions[$tag] = $version;
        }

        return $versions;
    }

    /**
     * Give a tag a new version: every key built with the old one is gone.
     */
    public function flush(string $tag): void
    {
        $this->cache->forever($this->key($tag), self::fresh());
    }

    private function key(string $tag): string
    {
        return $this->prefix.':tag:'.$tag;
    }

    private static function fresh(): string
    {
        return bin2hex(random_bytes(8));
    }
}
