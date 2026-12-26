<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;
use Ruvelo\QueryCache\QueryCacheServiceProvider;

abstract class TestCase extends Orchestra
{
    /** The cache store the test runs against. */
    protected string $store = 'array';

    /** @var list<string> SQL the database ran, since the last resetQueries() */
    protected array $queries = [];

    protected function getPackageProviders($app): array
    {
        return [QueryCacheServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        // As a fresh Laravel 13 app has it: the cache unserializes no PHP
        // classes, not even stdClass.
        $config->set('cache.serializable_classes', false);
        $config->set('cache.stores.array.serialize', true);
        $config->set('cache.stores.file.path', sys_get_temp_dir().'/query-cache-tests-'.getmypid());
        $config->set('cache.stores.database.connection', 'testing');
        $config->set('cache.stores.redis', ['driver' => 'redis', 'connection' => 'cache']);
        $config->set('database.redis.client', 'phpredis');
        $config->set('database.redis.cache', [
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'port' => (int) env('REDIS_PORT', 6379),
            // Flushed by the tests: never a database something else uses.
            'database' => (int) env('REDIS_TEST_DATABASE', 15),
        ]);
        $config->set('cache.default', $this->store);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        cache()->store($this->store)->clear();

        DB::listen(function ($query): void {
            // The database cache store shares the connection: its own
            // queries aren't the ones under test.
            if (! preg_match('/"cache(_locks)?"/', $query->sql)) {
                $this->queries[] = $query->sql;
            }
        });
    }

    protected function tearDown(): void
    {
        Model::clearBootedModels();

        parent::tearDown();
    }

    /**
     * How many queries the callback sends to the database.
     */
    protected function countQueries(callable $callback): int
    {
        $this->queries = [];
        $callback();

        return count($this->queries);
    }

    /**
     * Change rows behind Eloquent's back, so a cached result shows as stale.
     *
     * @param  array<string, mixed>  $values
     */
    protected function sneakyUpdate(string $table, array $values): void
    {
        DB::table($table)->update($values);
    }
}
