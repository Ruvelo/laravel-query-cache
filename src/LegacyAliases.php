<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache;

/**
 * Answers for rennokki/laravel-eloquent-query-cache's class names, so models
 * written for it run unchanged: `use Rennokki\QueryCache\Traits\QueryCacheable;`
 * is this package's trait, its Query\Builder this Builder, and so on.
 *
 * Registered by Composer's autoloader. Lazy: nothing loads until an old name
 * is used. composer.json conflicts with the old package, so the names are
 * free.
 *
 * @internal
 */
final class LegacyAliases
{
    private const NAMESPACE = 'rennokki\\querycache\\';

    /** @var array<string, class-string> Lower-case name, after the namespace => class, trait or interface */
    private const CLASSES = [
        'traits\\querycacheable' => Traits\QueryCacheable::class,
        'traits\\querycachemodule' => Traits\QueryCacheModule::class,
        'query\\builder' => Query\Builder::class,
        'flushquerycacheobserver' => FlushQueryCacheObserver::class,
        'contracts\\querycachemoduleinterface' => Contracts\QueryCacheModuleInterface::class,
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        spl_autoload_register(static function (string $class): void {
            $name = strtolower(ltrim($class, '\\'));

            if (str_starts_with($name, self::NAMESPACE) && isset(self::CLASSES[$name = substr($name, strlen(self::NAMESPACE))])) {
                class_alias(self::CLASSES[$name], $class);
            }
        });
    }

    /**
     * The old names this package answers for.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(
            fn (string $class): string => 'Rennokki\\QueryCache\\'.substr($class, strlen('Ruvelo\\QueryCache\\')),
            array_values(self::CLASSES),
        );
    }
}
