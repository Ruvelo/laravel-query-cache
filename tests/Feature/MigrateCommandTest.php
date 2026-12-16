<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Ruvelo\QueryCache\Tests\TestCase;
use Symfony\Component\Process\Process;

final class MigrateCommandTest extends TestCase
{
    private string $project;

    private string $originalBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = sys_get_temp_dir().'/query-cache-migrate-'.bin2hex(random_bytes(6));
        $this->originalBasePath = $this->app->basePath();

        $this->write('composer.json', '{"require": {"laravel/framework": "^12.0"}}');

        $this->write('app/Models/Post.php', <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Database\Eloquent\Model;
            use Rennokki\QueryCache\Traits\QueryCacheable;

            class Post extends Model
            {
                use QueryCacheable;

                public $cacheFor = 0;

                protected $cacheUsePlainKey = false;

                protected static $flushCacheOnUpdate = true;
            }

            PHP);

        $this->write('app/Observers/PostCacheObserver.php', <<<'PHP'
            <?php

            namespace App\Observers;

            class PostCacheObserver extends \Rennokki\QueryCache\FlushQueryCacheObserver
            {
            }

            PHP);

        $this->write('app/Support/Cached.php', <<<'PHP'
            <?php

            namespace App\Support;

            use Rennokki\QueryCache\{Traits\QueryCacheModule};

            class Cached
            {
                public function key(): string
                {
                    return cache()->get('leqc:sqlitegetselect * from "posts"');
                }

                public function builder(): string
                {
                    return 'Rennokki\\QueryCache\\Query\\Builder';
                }
            }

            PHP);

        $this->write('app/Untouched.php', "<?php\n\nnamespace App;\n\nclass Untouched {}\n");

        $this->app->setBasePath($this->project);
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBasePath);
        (new Filesystem)->deleteDirectory($this->project);

        parent::tearDown();
    }

    public function test_it_rewrites_the_app_and_points_out_what_to_check(): void
    {
        $this->assertSame(0, Artisan::call('query-cache:migrate', ['--force' => true]));
        $output = Artisan::output();

        foreach ([
            'app/Models/Post.php',
            '1 reference',
            'Change by hand',
            'app/Support/Cached.php:5',
            'Behaviour that changed on purpose',
            'app/Models/Post.php:12',
            'A cache time of 0 skips the cache now',
            'app/Models/Post.php:14',
            'hashes keys now',
            'app/Support/Cached.php:11',
            'include the database name',
            'Rewrote 3 files.',
        ] as $expected) {
            $this->assertStringContainsString($expected, $output);
        }

        $post = $this->read('app/Models/Post.php');
        $this->assertStringContainsString('use Ruvelo\QueryCache\Traits\QueryCacheable;', $post);
        $this->assertStringNotContainsString('Rennokki', $post);
        $this->assertStringContainsString('extends \Ruvelo\QueryCache\FlushQueryCacheObserver', $this->read('app/Observers/PostCacheObserver.php'));
        $this->assertStringContainsString("'Ruvelo\\\\QueryCache\\\\Query\\\\Builder'", $this->read('app/Support/Cached.php'));

        foreach (['app/Models/Post.php', 'app/Observers/PostCacheObserver.php', 'app/Support/Cached.php'] as $file) {
            $lint = new Process([PHP_BINARY, '-l', $this->project.'/'.$file]);
            $lint->run();
            $this->assertTrue($lint->isSuccessful(), $file.': '.$lint->getOutput());
        }
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $before = $this->read('app/Models/Post.php');

        $this->artisan('query-cache:migrate --dry-run')
            ->expectsOutputToContain('Would rewrite')
            ->expectsOutputToContain('Dry run: nothing written. Run it again without --dry-run to rewrite 3 files.')
            ->assertSuccessful();

        $this->assertSame($before, $this->read('app/Models/Post.php'));
    }

    public function test_it_asks_first(): void
    {
        $before = $this->read('app/Models/Post.php');

        $this->artisan('query-cache:migrate')
            ->expectsConfirmation('Rewrite 3 files?', 'no')
            ->expectsOutputToContain('Nothing written.')
            ->assertSuccessful();

        $this->assertSame($before, $this->read('app/Models/Post.php'));
    }

    public function test_without_an_answer_it_writes_nothing(): void
    {
        $before = $this->read('app/Models/Post.php');

        $this->artisan('query-cache:migrate --no-interaction')
            ->expectsOutputToContain('Nothing written: no one answered')
            ->assertFailed();

        $this->assertSame($before, $this->read('app/Models/Post.php'));
    }

    public function test_it_can_be_limited_to_some_paths(): void
    {
        $this->artisan('query-cache:migrate --force --path=app/Observers')
            ->expectsOutputToContain('Rewrote 1 file.')
            ->assertSuccessful();

        $this->assertStringContainsString('Rennokki', $this->read('app/Models/Post.php'));
    }

    public function test_nothing_to_do(): void
    {
        $this->artisan('query-cache:migrate --force --path=app/Untouched.php')
            ->expectsOutputToContain('nothing to do')
            ->assertSuccessful();
    }

    private function write(string $path, string $contents): void
    {
        $file = $this->project.'/'.$path;
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $contents);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->project.'/'.$path);
    }
}
