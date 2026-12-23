<?php

namespace Tests\Unit;

use Neobit\Core\Http\PublicFiles;
use PHPUnit\Framework\TestCase;

/**
 * 公開ディレクトリのファイルの、何を返すかの判断（Neobit\Core\Http\PublicFiles::find()）と、SSIの#includeの展開。
 * Laravelに頼らないので、Laravelを起動せずに、一時のディレクトリを公開ディレクトリにして確かめる。
 * 実際に送る応答は、Tests\Feature\PublicFilesTestで確かめる。
 */
class PublicFilesTest extends TestCase
{
    /** 管理画面のURLの頭 */
    private const ADMIN_PATH = 'app/admin';

    /** 一時のプロジェクトのディレクトリ。中のpublicを公開ディレクトリにする */
    private string $base;

    /** 展開の間、PHPのエラーログを書き出す先。展開できなかった命令のログを確かめるため */
    private string $errorLog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = str_replace('\\', '/', sys_get_temp_dir()).'/public-files-unit-'.uniqid();
        foreach ([
            'public/index.php' => '<?php // 入口',
            'public/page.html' => '<p>ページ</p>',
            'public/old.htm' => '<p>古いページ</p>',
            'public/old.shtml' => '<p>SSIのページ</p>',
            'public/ssi/index.shtml' => '<p>SSIの目次</p>',
            'public/ssi/index.php' => '<?php',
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

        $this->errorLog = $this->base.'/error.log';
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

    /** 公開ディレクトリの中にファイルを置く */
    private function put(string $path, string $content, ?int $modified = null): void
    {
        @mkdir(dirname($this->base.'/public/'.$path), 0777, true);
        file_put_contents($this->base.'/public/'.$path, $content);
        if ($modified !== null) {
            touch($this->base.'/public/'.$path, $modified);
        }
    }

    /**
     * 公開ディレクトリの中のページの#includeを展開する。[中身, 更新の日時]。
     * エラーログは一時のファイルに書かせる。PHPUnitがテストの本体の前に書き出し先を差し替え、終わった後に戻すため、ここで向ける。
     *
     * @return array{0: string, 1: int}
     */
    private function expandWithTime(string $path): array
    {
        ini_set('error_log', $this->errorLog);

        return PublicFiles::expandIncludes($this->real($path), $this->base.'/public', $this->base, self::ADMIN_PATH);
    }

    /** 公開ディレクトリの中のページの#includeを展開した中身 */
    private function expand(string $path): string
    {
        return $this->expandWithTime($path)[0];
    }

    /** 展開できなかった命令の場所に入る文 */
    private const ERROR = '[an error occurred while processing this directive]';

    /** 公開ディレクトリの中の、実際のパス */
    private function real(string $path): string
    {
        return (string) realpath($this->base.'/public/'.$path);
    }

    public function test_pages_and_scripts_are_found(): void
    {
        $this->assertSame([PublicFiles::HTML, $this->real('page.html')], $this->find('/page.html'));
        $this->assertSame([PublicFiles::HTML, $this->real('old.htm')], $this->find('/old.htm'));
        $this->assertSame([PublicFiles::HTML, $this->real('old.shtml')], $this->find('/old.shtml'));
        $this->assertSame([PublicFiles::SCRIPT, $this->real('inquiry/index.php')], $this->find('/inquiry/index.php'));
    }

    public function test_directory_urls_use_the_index_and_get_a_trailing_slash(): void
    {
        // 末尾の/があればindex。index.html・index.htm・index.shtml・index.phpの順に探す
        $this->assertSame([PublicFiles::HTML, $this->real('about/index.html')], $this->find('/about/'));
        $this->assertSame([PublicFiles::SCRIPT, $this->real('inquiry/index.php')], $this->find('/inquiry/'));
        $this->assertSame([PublicFiles::HTML, $this->real('both/index.htm')], $this->find('/both/'));
        $this->assertSame([PublicFiles::HTML, $this->real('ssi/index.shtml')], $this->find('/ssi/'));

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

    public function test_not_modified_compares_with_the_page_time(): void
    {
        $modified = 1_800_000_000;

        $this->assertTrue(PublicFiles::isNotModified($modified, gmdate('D, d M Y H:i:s', 1_800_000_000).' GMT'));
        $this->assertTrue(PublicFiles::isNotModified($modified, gmdate('D, d M Y H:i:s', 1_800_000_100).' GMT'));
        $this->assertFalse(PublicFiles::isNotModified($modified, gmdate('D, d M Y H:i:s', 1_799_999_999).' GMT'));
        $this->assertFalse(PublicFiles::isNotModified($modified, null));
        $this->assertFalse(PublicFiles::isNotModified($modified, '読めない日時'));
    }

    public function test_includes_are_resolved_like_apache(): void
    {
        $this->put('inc/header.html', '<header>ロゴ</header>');
        $this->put('inc/a b.html', '空白');
        $this->put('about/side.html', '横');
        $this->put('about/parts/footer.inc', '<footer>©</footer>');
        $this->put('about/company.html', implode("\n", [
            '<!--#include virtual="/inc/header.html" -->',
            '<!--# include virtual=\'side.html\'-->',
            '<!--#include virtual="../inc/header.html?x=1" -->',
            '<!--#include virtual="/inc/a%20b.html" -->',
            '<!--#include virtual=./side.html -->',
            '<!--#include file="parts/footer.inc" -->',
            '<!--#INCLUDE FILE="./side.html" -->',
        ]));

        $this->assertSame(implode("\n", [
            '<header>ロゴ</header>',
            '横',
            '<header>ロゴ</header>',
            '空白',
            '横',
            '<footer>©</footer>',
            '横',
        ]), $this->expand('about/company.html'));
    }

    public function test_nested_includes_are_resolved_from_the_included_file(): void
    {
        $this->put('inc/layout.html', '[<!--#include virtual="menu.txt" -->|<!--#include file="parts/logo.inc" -->]');
        $this->put('inc/menu.txt', 'メニュー');
        $this->put('inc/parts/logo.inc', 'ロゴ');
        $this->put('about/page.html', '<!--#include virtual="/inc/layout.html" -->本文');

        $this->assertSame('[メニュー|ロゴ]本文', $this->expand('about/page.html'));
    }

    public function test_includes_that_cannot_be_read_leave_the_error_message(): void
    {
        $this->put('inc/head.php', '<?php echo "動いた";');
        $this->put('inc/data.json', '{}');
        $this->put('inc/ok.html', 'OK');
        $this->put('storage/up.html', 'アップロード');
        $this->put('vendor/pkg/x.html', 'pkg');
        $this->put('.secret/x.html', '秘密');
        $this->put('app/admin/x.html', '管理画面');
        $this->put('about/page.html', '');

        foreach ([
            'virtual="/inc/head.php"',
            'virtual="/inc/data.json"',
            'virtual="/inc/"',
            'virtual="/inc/none.html"',
            'virtual="/storage/up.html"',
            'virtual="/vendor/pkg/x.html"',
            'virtual="/.secret/x.html"',
            'virtual="/app/admin/x.html"',
            'virtual="../../outside.html"',
            'virtual="/../outside.html"',
            'file="/inc/ok.html"',
            'file="../inc/ok.html"',
        ] as $attribute) {
            $this->put('about/page.html', '前<!--#include '.$attribute.' -->後');
            $this->assertSame('前'.self::ERROR.'後', $this->expand('about/page.html'), $attribute);
        }

        // 読み込めない命令があっても、残りは展開する
        $this->put('about/page.html', '<!--#include virtual="/inc/head.php" virtual="/inc/ok.html" --><!--#include virtual="/inc/ok.html" -->');
        $this->assertSame(self::ERROR.'OKOK', $this->expand('about/page.html'));

        // どのページのどの命令が、なぜ読めなかったかをログに書く
        $log = (string) file_get_contents($this->errorLog);
        $this->assertStringContainsString('SSI の #include を展開できません（/about/page.html の virtual="/inc/head.php"）。読み込めるのは html・htm・shtml・inc・txt のファイルだけです。', $log);
        $this->assertStringContainsString('（/about/page.html の virtual="/inc/none.html"）。ファイルが無いか、読み込めない場所です。', $log);
        $this->assertStringContainsString('（/about/page.html の file="../inc/ok.html"）。file には、そのページのディレクトリより下の場所だけを書けます。', $log);
    }

    public function test_loops_and_deep_nesting_are_stopped(): void
    {
        // 自分を読み込む輪
        $this->put('loop/a.html', 'A<!--#include virtual="b.html" -->');
        $this->put('loop/b.html', 'B<!--#include virtual="a.html" -->');
        $this->assertSame('AB'.self::ERROR, $this->expand('loop/a.html'));
        $this->assertStringContainsString('（/loop/b.html の virtual="a.html"）。自分自身を読み込んでいます。', (string) file_get_contents($this->errorLog));

        // 10段までは読み込み、11段目は読み込まない
        for ($level = 0; $level <= 11; $level++) {
            $this->put("deep/{$level}.html", $level.'<!--#include virtual="'.($level + 1).'.html" -->');
        }
        $this->assertSame('012345678910'.self::ERROR, $this->expand('deep/0.html'));
        $this->assertStringContainsString('（/deep/10.html の virtual="11.html"）。入れ子が10段を超えています。', (string) file_get_contents($this->errorLog));
    }

    public function test_other_directives_are_left_as_they_are(): void
    {
        $page = '<!--#echo var="DATE_LOCAL" --><!--#config timefmt="%Y" --><!--#exec cmd="ls" --><!--#include --><!-- #include virtual="/x.html" -->';
        $this->put('page.html', $page);

        $this->assertSame($page, $this->expand('page.html'));
    }

    public function test_the_newest_time_of_the_included_files_is_used(): void
    {
        $this->put('inc/header.html', '頭', 1_800_000_300);
        $this->put('inc/broken.html', '<!--#include virtual="/inc/none.html" -->', 1_800_000_200);
        $this->put('page.html', '<!--#include virtual="/inc/header.html" --><!--#include virtual="/inc/broken.html" -->', 1_800_000_100);
        $this->put('plain.html', '命令なし', 1_800_000_100);

        $this->assertSame(1_800_000_300, $this->expandWithTime('page.html')[1]);
        $this->assertSame(['命令なし', 1_800_000_100], $this->expandWithTime('plain.html'));
    }
}
