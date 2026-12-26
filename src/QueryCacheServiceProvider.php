<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache;

use Illuminate\Support\ServiceProvider;
use Ruvelo\QueryCache\Console\FlushCommand;
use Ruvelo\QueryCache\Console\MigrateCommand;
use Ruvelo\QueryCache\Support\PivotWrites;

/**
 * Optional: models cache without it. It brings the config file and the
 * query-cache:flush and query-cache:migrate commands.
 */
final class QueryCacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/query-cache.php', 'query-cache');
    }

    public function boot(): void
    {
        PivotWrites::listen();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/query-cache.php' => $this->app->configPath('query-cache.php'),
        ], 'query-cache-config');

        $this->commands([
            FlushCommand::class,
            MigrateCommand::class,
        ]);
    }
}
