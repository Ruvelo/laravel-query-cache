<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Migration;

/**
 * What the migration would change, and what to look at afterwards.
 *
 * @internal
 */
final readonly class Plan
{
    /**
     * @param  list<FileChange>  $changes
     * @param  list<Finding>  $findings
     */
    public function __construct(
        public array $changes,
        public array $findings,
    ) {}

    public function isEmpty(): bool
    {
        return $this->changes === [] && $this->findings === [];
    }

    /** @return list<Finding> */
    public function findings(string $kind): array
    {
        return array_values(array_filter($this->findings, fn (Finding $finding): bool => $finding->kind === $kind));
    }
}
