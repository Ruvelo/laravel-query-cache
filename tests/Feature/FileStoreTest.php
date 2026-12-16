<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

final class FileStoreTest extends CachingScenarios
{
    protected string $store = 'file';
}
