<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Ruvelo\QueryCache\QueryCache;
use Ruvelo\QueryCache\Traits\QueryCacheable;

/**
 * Flushes cached queries by model or tag, after a deploy or a data fix:
 *
 *     php artisan query-cache:flush Post Comment
 *     php artisan query-cache:flush --tag=featured
 */
final class FlushCommand extends Command
{
    protected $signature = 'query-cache:flush
        {models?* : Models whose cached queries to flush: Post, App\\Models\\Post...}
        {--tag=* : Tags to flush}
        {--store= : The cache store, for --tag (default: the package\'s)}';

    protected $description = 'Flush cached Eloquent queries, by model or by tag';

    public function handle(): int
    {
        $models = array_values(array_filter((array) $this->argument('models'), 'is_string'));
        $tags = array_values(array_filter((array) $this->option('tag'), fn (mixed $tag): bool => is_string($tag) && $tag !== ''));

        if ($models === [] && $tags === []) {
            $this->components->error('Name a model, or a tag with --tag.');

            return self::FAILURE;
        }

        $classes = [];

        foreach ($models as $model) {
            $class = $this->resolve($model);

            if ($class === null) {
                $this->components->error("No model [{$model}] that uses QueryCacheable.");

                return self::FAILURE;
            }

            $classes[] = $class;
        }

        foreach ($classes as $class) {
            $flush = [$class, 'flushQueryCache'];

            if (is_callable($flush)) {
                $flush();
            }

            $this->components->info("Flushed the cached queries of [{$class}].");
        }

        if ($tags !== []) {
            $store = $this->option('store');
            QueryCache::flush($tags, is_string($store) && $store !== '' ? $store : null);
            $this->components->info('Flushed the cached queries tagged ['.implode('], [', $tags).'].');
        }

        return self::SUCCESS;
    }

    /**
     * @return class-string<Model>|null
     */
    private function resolve(string $model): ?string
    {
        $model = ltrim(str_replace('/', '\\', $model), '\\');
        try {
            $namespace = $this->laravel->getNamespace();
        } catch (\RuntimeException) {
            $namespace = 'App\\';
        }

        foreach ([$model, $namespace.'Models\\'.$model, $namespace.$model] as $class) {
            if (class_exists($class)
                && is_subclass_of($class, Model::class)
                && in_array(QueryCacheable::class, class_uses_recursive($class), true)) {
                /** @var class-string<Model> $class */
                return $class;
            }
        }

        return null;
    }
}
