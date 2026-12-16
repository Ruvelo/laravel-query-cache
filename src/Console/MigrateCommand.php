<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Console;

use Illuminate\Console\Command;
use Ruvelo\QueryCache\Migration\QueryCacheMigrator;
use Ruvelo\QueryCache\Migration\Runner;

/**
 * Rewrites rennokki/laravel-eloquent-query-cache's class names to this package's.
 * Optional: the old names keep working.
 */
final class MigrateCommand extends Command
{
    protected $signature = 'query-cache:migrate
        {--path=* : Only these files or directories, from the project root (default: everything but vendor, node_modules and storage)}
        {--dry-run : Show what would change, and write nothing}
        {--force : Rewrite without asking}';

    protected $description = 'Move this app\'s code from rennokki/laravel-eloquent-query-cache\'s class names to ruvelo/laravel-query-cache\'s, and point out what behaves differently';

    public function handle(): int
    {
        $paths = array_values(array_filter((array) $this->option('path'), fn (mixed $path): bool => is_string($path) && $path !== ''));

        return (new Runner(new QueryCacheMigrator($this->laravel->basePath(), $paths)))
            ->run($this->input, $this->output, (bool) $this->option('dry-run'), (bool) $this->option('force'));
    }
}
