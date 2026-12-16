<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Migration;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Moves an app's code from rennokki/laravel-eloquent-query-cache's class
 * names to this package's, and points out the settings that behave
 * differently on purpose.
 *
 * The old names keep working without it (see LegacyAliases): this is
 * tidying, for code that reads as what it runs.
 *
 * @internal
 */
final class QueryCacheMigrator
{
    /** Directory names skipped wherever they are. */
    private const SKIP_NAMES = ['.git', 'vendor', 'node_modules', '.idea', '.vscode', '.phpunit.cache'];

    /** Paths, from the project root, skipped too. */
    private const SKIP_PATHS = ['storage', 'bootstrap/cache', 'public/build', 'public/vendor'];

    private const MAX_FILE_SIZE = 2_000_000;

    /** A class under Rennokki\QueryCache, with one or two backslashes (in strings). */
    private const CLASS_NAME = '#Rennokki(\\\\{1,2})QueryCache\1((?:\w+\1)?\w+)\b#i';

    /** Lower-case name after Rennokki\QueryCache\, with / for backslashes => this package's. */
    private const CLASSES = [
        'traits/querycacheable' => ['Traits', 'QueryCacheable'],
        'traits/querycachemodule' => ['Traits', 'QueryCacheModule'],
        'query/builder' => ['Query', 'Builder'],
        'flushquerycacheobserver' => ['FlushQueryCacheObserver'],
        'contracts/querycachemoduleinterface' => ['Contracts', 'QueryCacheModuleInterface'],
    ];

    /** What's left once the known names are rewritten, such as grouped imports. */
    private const LEFTOVER = '#Rennokki\\\\{1,2}QueryCache\b#i';

    /** Files worth checking for the settings that changed. */
    private const USES_QUERY_CACHE = '#Ruvelo\\\\{1,2}QueryCache\b|\bQueryCacheable\b#';

    /** @var array<string, string> A line's pattern => what changed */
    private const CHANGED = [
        '#(?:cacheFor\s*\(\s*0\s*\)|\$cacheFor\s*=\s*0\s*;)#' => 'A cache time of 0 skips the cache now, as it does for Laravel\'s Cache::put(); the old package cached forever. For forever, use cacheForever() or -1.',
        '#\$cacheUsePlainKey\s*=\s*false\b#' => '$cacheUsePlainKey = false hashes keys now. The old package kept them plain whenever the property existed, whatever its value.',
        '#[\'"]leqc:#' => 'Cache keys now include the database name and, on stores without tags, the tags\' versions: a key written out by hand won\'t match. Ask the query for it with getCacheKey().',
    ];

    /**
     * @param  string  $basePath  The project's root: where composer.json is
     * @param  list<string>  $paths  Files or directories to scan, from the root or absolute; empty for the whole project
     */
    public function __construct(
        private readonly string $basePath,
        private readonly array $paths = [],
    ) {}

    public function plan(): Plan
    {
        $changes = [];
        $findings = [];

        foreach ($this->files() as $path) {
            $original = @file_get_contents($path);

            if (! is_string($original)) {
                continue;
            }

            $relative = $this->relative($path);
            [$updated, $references] = self::rewrite($original);

            if ($updated !== $original) {
                $changes[] = new FileChange($relative, $path, $original, $updated, $references);
            }

            array_push($findings, ...self::inspect($relative, $updated, $references > 0));
        }

        return new Plan($changes, $findings);
    }

    public function apply(Plan $plan): void
    {
        foreach ($plan->changes as $change) {
            if (file_put_contents($change->absolutePath, $change->updated, LOCK_EX) === false) {
                throw new RuntimeException("Couldn't write {$change->path}.");
            }
        }
    }

    /**
     * @return array{string, int} The new contents, and how many class names were rewritten
     */
    public static function rewrite(string $contents): array
    {
        $references = 0;
        $contents = (string) preg_replace_callback(self::CLASS_NAME, function (array $match) use (&$references): string {
            $separator = $match[1];
            $name = self::CLASSES[strtolower(str_replace($separator, '/', $match[2]))] ?? null;

            if ($name === null) {
                return $match[0];
            }

            $references++;

            return implode($separator, ['Ruvelo', 'QueryCache', ...$name]);
        }, $contents);

        if ($references > 0) {
            $contents = self::removeDuplicateImports($contents);
        }

        return [$contents, $references];
    }

    /**
     * A file importing both the old and the new class would now import the
     * same one twice, which PHP refuses.
     */
    private static function removeDuplicateImports(string $contents): string
    {
        $seen = [];

        return (string) preg_replace_callback(
            '#^[ \t]*use[ \t]+\\\\?(Ruvelo\\\\QueryCache\\\\[\w\\\\]+)(?:[ \t]+as[ \t]+(\w+))?[ \t]*;[ \t]*(\R|$)#mi',
            function (array $match) use (&$seen): string {
                $alias = $match[2] !== '' ? $match[2] : substr((string) strrchr('\\'.$match[1], '\\'), 1);
                $key = strtolower($match[1].' as '.$alias);

                if (isset($seen[$key])) {
                    return '';
                }

                $seen[$key] = true;

                return $match[0];
            },
            $contents,
        );
    }

    /**
     * @return list<Finding>
     */
    private static function inspect(string $path, string $contents, bool $mentionedOldPackage): array
    {
        $findings = [];
        $lines = preg_split('/\R/', $contents) ?: [];

        foreach ($lines as $index => $line) {
            if (preg_match(self::LEFTOVER, $line)) {
                $findings[] = new Finding($path, $index + 1, 'Still mentions Rennokki\QueryCache: change this one by hand (the old name works, but reads as the old package).', Finding::MANUAL);
            }
        }

        if (! $mentionedOldPackage && ! preg_match(self::USES_QUERY_CACHE, $contents)) {
            return $findings;
        }

        foreach ($lines as $index => $line) {
            foreach (self::CHANGED as $pattern => $message) {
                if (preg_match($pattern, $line)) {
                    $findings[] = new Finding($path, $index + 1, $message, Finding::BEHAVIOUR);
                }
            }
        }

        return $findings;
    }

    /** @return iterable<string> */
    private function files(): iterable
    {
        $roots = $this->paths === [] ? [$this->basePath] : array_map($this->absolute(...), $this->paths);

        foreach (array_unique($roots) as $root) {
            if (is_file($root)) {
                yield $root;

                continue;
            }

            if (! is_dir($root)) {
                continue;
            }

            $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO);
            $filter = new RecursiveCallbackFilterIterator(
                $directory,
                fn (SplFileInfo $file, string $key, RecursiveIterator $iterator): bool => $iterator->hasChildren()
                    ? ! $this->skipped($file)
                    : str_ends_with($file->getFilename(), '.php') && $file->getSize() <= self::MAX_FILE_SIZE,
            );

            $found = [];
            foreach (new RecursiveIteratorIterator($filter) as $file) {
                if ($file instanceof SplFileInfo && ! $file->isLink()) {
                    $found[] = $file->getPathname();
                }
            }

            sort($found);

            yield from $found;
        }
    }

    private function skipped(SplFileInfo $directory): bool
    {
        if (in_array($directory->getFilename(), self::SKIP_NAMES, true) || $directory->isLink()) {
            return true;
        }

        return in_array($this->relative($directory->getPathname()), self::SKIP_PATHS, true);
    }

    private function absolute(string $path): string
    {
        $path = rtrim($path, '/\\');

        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) ? $path : $this->basePath.'/'.$path;
    }

    private function relative(string $path): string
    {
        $base = str_replace('\\', '/', rtrim($this->basePath, '/\\').'/');
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
