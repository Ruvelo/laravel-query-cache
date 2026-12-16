<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;

/**
 * An app's test suite wraps each test in a transaction: that one doesn't
 * count as the app's own.
 */
final class TestTransactionsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_queries_cache_inside_a_tests_transaction(): void
    {
        $this->assertSame(1, DB::transactionLevel());

        Post::create(['title' => 'A']);
        Post::cacheFor(60)->get();

        $this->assertSame(0, $this->countQueries(fn () => Post::cacheFor(60)->get()));
    }

    public function test_the_apps_own_transactions_still_count(): void
    {
        Post::create(['title' => 'A']);

        DB::transaction(function () {
            Post::cacheFor(60)->get();
            $this->assertSame(1, $this->countQueries(fn () => Post::cacheFor(60)->get()));
        });
    }
}
