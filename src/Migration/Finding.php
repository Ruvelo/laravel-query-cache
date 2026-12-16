<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Migration;

/**
 * A line worth a look after the migration.
 *
 * @internal
 */
final readonly class Finding
{
    /** A call or setting that behaves differently on purpose. */
    public const BEHAVIOUR = 'behaviour';

    /** Something the migration couldn't rewrite. */
    public const MANUAL = 'manual';

    public function __construct(
        public string $path,
        public int $line,
        public string $message,
        public string $kind,
    ) {}

    public function location(): string
    {
        return $this->path.':'.$this->line;
    }
}
