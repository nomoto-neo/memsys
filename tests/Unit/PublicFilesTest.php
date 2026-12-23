<?php

namespace Tests\Unit;

use Neobit\Core\Http\PublicFiles;
use PHPUnit\Framework\TestCase;

/**
 * 公開ディレクトリのファイルの、何を返すかの判断（Neobit\Core\Http\PublicFiles::find()）。
 * Laravelに頼らないので、Laravelを起動せずに、一時のディレクトリを公開ディレクトリにして確かめる。
 * 実際に送る応答は、Tests\Feature\PublicFilesTestで確かめる。
 */
class PublicFilesTest extends TestCase
{
    /** 管理画面のURLの頭 */
    private const ADMIN_PATH = 'app/admin';

    /** 一時のプロジェクトのディレクトリ。中のpublicを公開ディレクトリにする */
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = str_replace('\\', '/', sys_get_temp_dir()).'/public-files-unit-'.uniqid();
        foreach ([
            'public/index.php' => '<?php // 入口',
            'public/page.html' => '<p>ページ</p>',
            'public/old.htm' => '<p>古いページ</p>',
            'public/index.html' => '<p>トップのHTML</p>',
            'public/about/index.html' => '<p>会社案内</p>',
            'public/inquiry/index.php' => '<?php echo "お問い合わせ";',
            'public/both/index.htm' => '<p>htm</p>',
            'public/both/index.php' => '<?php',
            'public/empty/note.txt' => 'text',
            'public/storage/shell.php' => '<?php',
            'public/vendor/page.html' => '<p>vendor</p>',
            'public/.hidden/page.html' => '<p>hidden</p>',
            'public/app/admin/page.html' => '<p>管理画面の下</p>',
            'public/app/system/page.html' => '<p>本体の中</p>',
            'public/style.txt' => 'text',
            'outside.html' => '<p>外</p>',
        ] as $path => $content) {
            @mkdir(dirname($this->base.'/'.$path), 0777, true);
            file_put_contents($this->base.'/'.$path, $content);
        }
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->base);

        parent::tearDown();
    }

    private function deleteDirectory(string $directory): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }

    /** 公開ディレクトリと、本体をその外に置く形（置き方 A）で探す */
    private function find(string $path, ?string $baseDir = null): ?array
    {
        return PublicFiles::find($path, $this->base.'/public', $baseDir ?? $this->base, self::ADMIN_PATH);
    }

    /** 公開ディレクトリの中の、実際のパス */
    private function real(string $path): string
    {
        return (string) realpath($this->base.'/public/'.$path);
    }

    public function test_pages_and_scripts_are_found(): void
    {
        $this->assertSame([PublicFiles::HTML, $this->real('page.html')], $this->find('/page.html'));
        $this->assertSame([PublicFiles::HTML, $this->real('old.htm')], $this->find('/old.htm'));
        $this->assertSame([PublicFiles::SCRIPT, $this->real('inquiry/index.php')], $this->find('/inquiry/index.php'));
    }

    public function test_directory_urls_use_the_index_and_get_a_trailing_slash(): void
    {
        // 末尾の/があればindex。index.html・index.htm・index.phpの順に探す
        $this->assertSame([PublicFiles::HTML, $this->real('about/index.html')], $this->find('/about/'));
        $this->assertSame([PublicFiles::SCRIPT, $this->real('inquiry/index.php')], $this->find('/inquiry/'));
        $this->assertSame([PublicFiles::HTML, $this->real('both/index.htm')], $this->find('/both/'));

        // 末尾の/が無ければ、付けたURLへ移す
        $this->assertSame([PublicFiles::ADD_SLASH, null], $this->find('/about'));

        // 中にindexが無いディレクトリと、末尾に/を付けたファイルは、Laravelに渡す
        $this->assertNull($this->find('/empty/'));
        $this->assertNull($this->find('/empty'));
        $this->assertNull($this->find('/page.html/'));
    }

    public function test_files_outside_the_allowed_places_are_left_to_laravel(): void
    {
        foreach ([
            '/',
            '/index.php',
            '/storage/shell.php',
            '/vendor/page.html',
            '/.hidden/page.html',
            '/app/admin/page.html',
            '/app/admin',
            '/style.txt',
            '/missing.html',
            '/about/../../outside.html',
        ] as $path) {
            $this->assertNull($this->find($path), $path);
        }

        // 本体を公開ディレクトリの中に置く形（置き方 B）では、本体の中を返さない
        $this->assertNull($this->find('/app/system/page.html', $this->base.'/public/app/system'));
        $this->assertNotNull($this->find('/app/system/page.html'));
    }

    public function test_not_modified_compares_with_the_file_time(): void
    {
        $file = $this->real('page.html');
        touch($file, 1_800_000_000);

        $this->assertTrue(PublicFiles::isNotModified($file, gmdate('D, d M Y H:i:s', 1_800_000_000).' GMT'));
        $this->assertTrue(PublicFiles::isNotModified($file, gmdate('D, d M Y H:i:s', 1_800_000_100).' GMT'));
        $this->assertFalse(PublicFiles::isNotModified($file, gmdate('D, d M Y H:i:s', 1_799_999_999).' GMT'));
        $this->assertFalse(PublicFiles::isNotModified($file, null));
        $this->assertFalse(PublicFiles::isNotModified($file, '読めない日時'));
    }
}
