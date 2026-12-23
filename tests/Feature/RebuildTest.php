<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\FileViewFinder;
use Neobit\Core\Operations\ViewRebuilder;
use Tests\TestCase;

/**
 * 画面の作り直し（Neobit\Core\Operations\ViewRebuilder）。
 * 手元の画面を書き換えないよう、作業用のディレクトリに、元のファイルとコンパイル済みの画面を作る。
 */
class RebuildTest extends TestCase
{
    /** 作業用のディレクトリ（プロジェクトの直下に見立てる） */
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/neobit-rebuild-'.uniqid();
        File::ensureDirectoryExists($this->base.'/resources/views');
        File::ensureDirectoryExists($this->base.'/bootstrap/cache/views');
        file_put_contents($this->base.'/resources/views/top.blade.php', '<p>{{ $name }}</p>');
        file_put_contents($this->base.'/bootstrap/cache/views/.gitignore', '*
!.gitignore
');

        // 画面の場所とコンパイル済みの置き場所を、作業用のディレクトリにする
        config(['view.compiled' => $this->base.'/bootstrap/cache/views']);
        $this->app->instance('blade.compiler', new BladeCompiler(new Filesystem(), $this->base.'/bootstrap/cache/views', $this->base));
        $this->app['view']->setFinder(new FileViewFinder(new Filesystem(), [$this->base.'/resources/views']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    private function rebuilder(): ViewRebuilder
    {
        return new ViewRebuilder($this->base);
    }

    /** 元のファイルを書き換える。日時が同じ秒にならないよう、日時も進める */
    private function touchSource(string $path, string $contents): void
    {
        file_put_contents($this->base.'/'.$path, $contents);
        touch($this->base.'/'.$path, time() + 10);
    }

    public function test_first_run_only_records_the_signature(): void
    {
        $done = $this->rebuilder()->run();

        $this->assertStringContainsString('しるしを記録しました', $done[0]['message']);
        $this->assertFileExists($this->base.'/bootstrap/cache/rebuild.json');
        $this->assertSame([], glob($this->base.'/bootstrap/cache/views/*.php'));

        // 何も変わっていなければ、何もしない
        $this->assertSame([], $this->rebuilder()->run());
    }

    public function test_changed_view_is_compiled_and_removed_view_is_cleaned(): void
    {
        $this->rebuilder()->run();

        // 画面を足すと、全部をコンパイルする
        $this->touchSource('resources/views/news.blade.php', '<h1>お知らせ</h1>');
        $done = $this->rebuilder()->run();

        $this->assertStringContainsString('画面を作り直しました', $done[0]['message']);
        $this->assertCount(2, glob($this->base.'/bootstrap/cache/views/*.php'));
        $this->assertFileExists($this->base.'/bootstrap/cache/views/.gitignore');
        $this->assertDirectoryDoesNotExist($this->base.'/bootstrap/cache/views_next');
        $this->assertDirectoryDoesNotExist($this->base.'/bootstrap/cache/views_old');

        // 画面を消すと、そのコンパイル済みファイルも消す
        unlink($this->base.'/resources/views/news.blade.php');
        $this->rebuilder()->run();

        $this->assertCount(1, glob($this->base.'/bootstrap/cache/views/*.php'));
    }

    public function test_failed_compile_keeps_the_previous_views_and_is_not_retried(): void
    {
        $this->rebuilder()->run(force: true);
        $compiled = glob($this->base.'/bootstrap/cache/views/*.php');

        // 仮のディレクトリの場所にファイルがあると、作り直しに失敗する。前のものは残す
        $this->touchSource('resources/views/news.blade.php', '<h1>お知らせ</h1>');
        file_put_contents($this->base.'/bootstrap/cache/views_next', '');
        $done = $this->rebuilder()->run();

        $this->assertFalse($done[0]['ok']);
        $this->assertStringContainsString('画面の作り直しに失敗しました', $done[0]['message']);
        $this->assertSame($compiled, glob($this->base.'/bootstrap/cache/views/*.php'));

        // 元のファイルがまた変わるまでは、作り直さない
        $this->assertSame([], $this->rebuilder()->run());
    }

    public function test_force_rebuilds_even_if_nothing_changed(): void
    {
        $this->rebuilder()->run();

        $done = $this->rebuilder()->run(force: true);

        $this->assertSame(['views'], array_column($done, 'kind'));
        $this->assertStringContainsString('1ファイル', $done[0]['message']);
    }

    public function test_rebuilt_views_directory_lets_the_group_write(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('ディレクトリの権限は、Linuxでだけ試せる');
        }

        // 作るときの権限を狭くしても、作り直した置き場所はset_permissions.shと同じ形になる
        $umask = umask(0022);
        try {
            $this->rebuilder()->run(force: true);
        } finally {
            umask($umask);
        }

        $this->assertSame(02770, fileperms($this->base.'/bootstrap/cache/views') & 07777);
    }

    public function test_command_shows_the_results(): void
    {
        $this->app->setBasePath($this->base);

        $this->artisan('neobit:rebuild')
            ->expectsOutputToContain('しるしを記録しました')
            ->assertSuccessful();

        // 何も変わっていなければ、そう出す
        $this->artisan('neobit:rebuild')
            ->expectsOutputToContain('作り直すときは --force を付けてください。')
            ->doesntExpectOutputToContain('。.')
            ->assertSuccessful();

        // 作り直したときは、結果を出す
        $this->artisan('neobit:rebuild', ['--force' => true])
            ->expectsOutputToContain('画面を作り直しました')
            ->assertSuccessful();
    }

    public function test_second_run_waits_while_the_lock_is_held(): void
    {
        $first = $this->rebuilder();
        $this->assertTrue($first->lock());
        $this->assertFalse($this->rebuilder()->lock());
        $first->unlock();

        $third = $this->rebuilder();
        $this->assertTrue($third->lock());
        $third->unlock();
    }
}
