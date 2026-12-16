<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

final class RedisStoreTest extends CachingScenarios
{
    protected string $store = 'redis';

    protected function setUp(): void
    {
        if (! extension_loaded('redis') || ! @fsockopen((string) (getenv('REDIS_HOST') ?: '127.0.0.1'), (int) (getenv('REDIS_PORT') ?: 6379))) {
            $this->markTestSkipped('No Redis server to test against.');
        }

        parent::setUp();
    }
}
