<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Migration;

/**
 * One file the migration rewrites.
 *
 * @internal
 */
final readonly class FileChange
{
    public function __construct(
        /** From the project's root, for display. */
        public string $path,
        public string $absolutePath,
        public string $original,
        public string $updated,
        /** Class names rewritten. */
        public int $references,
    ) {}

    public function summary(): string
    {
        return $this->references.' '.($this->references === 1 ? 'reference' : 'references');
    }
}
