<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

final class DatabaseStoreTest extends CachingScenarios
{
    protected string $store = 'database';
}
