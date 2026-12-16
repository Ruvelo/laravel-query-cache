<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ruvelo\QueryCache\Tests\Fixtures\Models\Post;
use Ruvelo\QueryCache\Tests\TestCase;

final class KeysTest extends TestCase
{
    protected string $store = 'file';

    public function test_plain_keys_name_the_connection_database_method_and_query(): void
    {
        Post::create(['title' => 'A']);
        $query = Post::cacheFor(60)->withPlainKey()->where('title', 'A')->toBase();
        $query->columns = ['*'];

        $key = $query->getCacheKey();

        $this->assertStringStartsWith('leqc:testing::memory::get::select * from "posts" where "title" = ?', $key);
        $this->assertStringContainsString(serialize(['A']), $key);

        Post::cacheFor(60)->withPlainKey()->where('title', 'A')->get();
        $this->assertSame(['query-cache:rows'], array_keys(Cache::get($key)));
    }

    public function test_keys_are_hashed_by_default(): void
    {
        $query = Post::cacheFor(60)->getQuery();

        $this->assertMatchesRegularExpression('/^leqc:[0-9a-f]{64}$/', $query->getCacheKey());
        $this->assertMatchesRegularExpression('/^custom:[0-9a-f]{64}$/', $query->cachePrefix('custom')->getCacheKey());
    }

    public function test_the_prefix_comes_from_the_config(): void
    {
        config(['query-cache.prefix' => 'app-queries']);

        $this->assertStringStartsWith('app-queries:', Post::cacheFor(60)->getQuery()->getCacheKey());
    }

    public function test_tenants_sharing_a_connection_name_get_their_own_results(): void
    {
        $databases = [];

        foreach (['tenant-a', 'tenant-b'] as $tenant) {
            $databases[$tenant] = tempnam(sys_get_temp_dir(), $tenant);
            config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => $databases[$tenant], 'prefix' => '']]);
            DB::purge('tenant');
            Schema::connection('tenant')->create('posts', function ($table) {
                $table->id();
                $table->string('title');
                $table->unsignedInteger('views')->default(0);
                $table->foreignId('author_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
            DB::connection('tenant')->table('posts')->insert(['title' => "Post of {$tenant}"]);
        }

        $titles = [];

        foreach (['tenant-a', 'tenant-b'] as $tenant) {
            config(['database.connections.tenant.database' => $databases[$tenant]]);
            DB::purge('tenant');
            $titles[] = Post::on('tenant')->cacheFor(60)->value('title');
        }

        $this->assertSame(['Post of tenant-a', 'Post of tenant-b'], $titles);

        array_map('unlink', $databases);
    }
}
