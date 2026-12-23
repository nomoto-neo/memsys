<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Neobit\Core\Operations\PackagePublisher;
use RuntimeException;
use Tests\TestCase;

/**
 * 設定の見本・メールのテンプレート・JSとCSSを案件へ写す仕組み（Neobit\Core\Operations\PackagePublisher・neobit:publish）。
 * 手元の案件を書き換えないよう、作業用のディレクトリに、パッケージと案件を作る。
 */
class PackagePublishTest extends TestCase
{
    /** 作業用のパッケージの直下 */
    private string $package;

    /** 作業用の案件の直下 */
    private string $project;

    protected function setUp(): void
    {
        parent::setUp();

        $base = sys_get_temp_dir().'/neobit-publish-'.uniqid();
        $this->package = $base.'/package';
        $this->project = $base.'/project';
        File::ensureDirectoryExists($this->package.'/stubs/config');
        File::ensureDirectoryExists($this->package.'/resources/mail-templates');
        File::ensureDirectoryExists($this->project.'/config');
        $this->putPackage('stubs/config/neobit.php', "<?php\n\nreturn [\n    // 'a' => 1,\n];\n");
        $this->putPackage('resources/mail-templates/notice.blade.php', "Subject: お知らせ\n\n<p>本文</p>\n");

        // コマンドも、作業用のディレクトリを見る写し手を使う
        $this->app->bind(PackagePublisher::class, fn () => $this->publisher());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->package));

        parent::tearDown();
    }

    public function test_first_publish_copies_everything_and_records_hashes(): void
    {
        $results = $this->publisher()->publish();

        $this->assertSame([
            'config/neobit.php' => PackagePublisher::COPIED,
            'resources/mail-templates/notice.blade.php' => PackagePublisher::COPIED,
        ], $results);
        $this->assertFileEquals($this->package.'/stubs/config/neobit.php', $this->project.'/config/neobit.php');
        $this->assertFileEquals($this->package.'/resources/mail-templates/notice.blade.php', $this->project.'/resources/mail-templates/notice.blade.php');

        // 記録は、説明と、パスごとのハッシュ
        $record = json_decode(file_get_contents($this->project.'/neobit-publish.json'), true);
        $this->assertSame(['_', 'config/neobit.php', 'resources/mail-templates/notice.blade.php'], array_keys($record));
        $this->assertStringStartsWith('sha256:', $record['config/neobit.php']);
    }

    public function test_first_publish_records_a_file_that_is_already_the_same(): void
    {
        $this->putProject('config/neobit.php', file_get_contents($this->package.'/stubs/config/neobit.php'));

        $results = $this->publisher()->publish();

        $this->assertArrayNotHasKey('config/neobit.php', $results);
        $this->assertArrayHasKey('config/neobit.php', $this->record());
    }

    public function test_first_publish_puts_pkgnew_beside_a_different_file(): void
    {
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['a' => 2];\n");

        $results = $this->publisher()->publish();

        $this->assertSame(PackagePublisher::PKGNEW, $results['config/neobit.php.pkgnew']);
        $this->assertSame("<?php\n\nreturn ['a' => 2];\n", file_get_contents($this->project.'/config/neobit.php'));
        $this->assertFileEquals($this->package.'/stubs/config/neobit.php', $this->project.'/config/neobit.php.pkgnew');
    }

    public function test_nothing_happens_while_the_package_is_unchanged(): void
    {
        $this->publisher()->publish();
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['a' => 2];\n");
        $recordBefore = file_get_contents($this->project.'/neobit-publish.json');

        $this->assertSame([], $this->publisher()->publish());
        $this->assertSame($recordBefore, file_get_contents($this->project.'/neobit-publish.json'));
        $this->assertFileDoesNotExist($this->project.'/config/neobit.php.pkgnew');
    }

    public function test_a_deleted_file_comes_back_only_when_the_package_changes(): void
    {
        $this->publisher()->publish();
        unlink($this->project.'/resources/mail-templates/notice.blade.php');

        // パッケージが変わらない間は戻さない
        $this->assertSame([], $this->publisher()->publish());
        $this->assertFileDoesNotExist($this->project.'/resources/mail-templates/notice.blade.php');

        // 変わったら写す
        $this->putPackage('resources/mail-templates/notice.blade.php', "Subject: お知らせ\n\n<p>新しい本文</p>\n");
        $this->assertSame(['resources/mail-templates/notice.blade.php' => PackagePublisher::COPIED], $this->publisher()->publish());
    }

    public function test_an_untouched_copy_is_replaced(): void
    {
        $this->publisher()->publish();
        $this->putPackage('resources/mail-templates/notice.blade.php', "Subject: お知らせ\n\n<p>新しい本文</p>\n");

        $results = $this->publisher()->publish();

        $this->assertSame(['resources/mail-templates/notice.blade.php' => PackagePublisher::REPLACED], $results);
        $this->assertStringContainsString('新しい本文', file_get_contents($this->project.'/resources/mail-templates/notice.blade.php'));
    }

    public function test_an_untouched_copy_with_crlf_is_still_replaced(): void
    {
        // Windowsのgitが改行をCRLFにして取り出しても、手を入れたとみなさない
        $this->publisher()->publish();
        $file = $this->project.'/config/neobit.php';
        file_put_contents($file, str_replace("\n", "\r\n", file_get_contents($file)));
        $this->putPackage('stubs/config/neobit.php', "<?php\n\nreturn [\n    // 'a' => 1,\n    // 'b' => 2,\n];\n");

        $this->assertSame(['config/neobit.php' => PackagePublisher::REPLACED], $this->publisher()->publish());
    }

    public function test_a_copy_already_matching_the_new_package_only_updates_the_record(): void
    {
        $this->publisher()->publish();
        $new = "<?php\n\nreturn [\n    // 'a' => 1,\n    // 'b' => 2,\n];\n";
        $this->putPackage('stubs/config/neobit.php', $new);
        $this->putProject('config/neobit.php', $new);
        $recordBefore = $this->record()['config/neobit.php'];

        $this->assertSame([], $this->publisher()->publish());
        $this->assertNotSame($recordBefore, $this->record()['config/neobit.php']);
    }

    public function test_an_edited_copy_is_kept_and_the_new_one_goes_to_pkgnew(): void
    {
        $this->publisher()->publish();
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['a' => 2];\n");
        $this->putProject('config/neobit.php.pkgnew', '古い見本');
        $this->putPackage('stubs/config/neobit.php', "<?php\n\nreturn [\n    // 'a' => 1,\n    // 'b' => 2,\n];\n");

        $results = $this->publisher()->publish();

        $this->assertSame(['config/neobit.php.pkgnew' => PackagePublisher::PKGNEW], $results);
        $this->assertSame("<?php\n\nreturn ['a' => 2];\n", file_get_contents($this->project.'/config/neobit.php'));
        // 前の.pkgnewは、新しいものに上書きする
        $this->assertFileEquals($this->package.'/stubs/config/neobit.php', $this->project.'/config/neobit.php.pkgnew');
        $this->assertSame(['config/neobit.php.pkgnew'], array_keys($this->publisher()->pending()));
    }

    public function test_a_pkgnew_no_longer_needed_is_removed(): void
    {
        $this->publisher()->publish();
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['a' => 2];\n");
        $this->putPackage('stubs/config/neobit.php', "<?php\n\nreturn ['b' => 2];\n");
        $this->publisher()->publish();

        // 見比べて、案件のファイルを新しい見本と同じにした
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['b' => 2];\n");

        $this->assertSame(['config/neobit.php.pkgnew' => PackagePublisher::PKGNEW_REMOVED], $this->publisher()->publish());
        $this->assertFileDoesNotExist($this->project.'/config/neobit.php.pkgnew');
    }

    public function test_a_file_gone_from_the_package_is_kept_and_reported(): void
    {
        $this->publisher()->publish();
        unlink($this->package.'/resources/mail-templates/notice.blade.php');

        $results = $this->publisher()->publish();

        $this->assertSame(['resources/mail-templates/notice.blade.php' => PackagePublisher::GONE], $results);
        $this->assertFileExists($this->project.'/resources/mail-templates/notice.blade.php');
        $this->assertArrayNotHasKey('resources/mail-templates/notice.blade.php', $this->record());
    }

    public function test_scripts_and_styles_are_copied_to_the_public_directory(): void
    {
        $this->putPackage('resources/js/global.js', "console.log(1);\n");
        $this->putPackage('resources/css/global.css', "body {}\n");

        $results = $this->publisher()->publish();

        $this->assertSame(PackagePublisher::COPIED, $results['public/vendor/pkg/js/global.js']);
        $this->assertSame(PackagePublisher::COPIED, $results['public/vendor/pkg/css/global.css']);
        $this->assertFileEquals($this->package.'/resources/js/global.js', $this->project.'/public/vendor/pkg/js/global.js');
        $this->assertFileEquals($this->package.'/resources/css/global.css', $this->project.'/public/vendor/pkg/css/global.css');

        // 記録は付けない
        $this->assertArrayNotHasKey('public/vendor/pkg/js/global.js', $this->record());

        // 中身が同じなら、書き直さない
        $this->assertArrayNotHasKey('public/vendor/pkg/js/global.js', $this->publisher()->publish());
    }

    public function test_an_edited_script_is_overwritten_without_pkgnew(): void
    {
        $this->putPackage('resources/js/global.js', "console.log(1);\n");
        $this->publisher()->publish();
        $this->putProject('public/vendor/pkg/js/global.js', "console.log('案件で直した');\n");

        $results = $this->publisher()->publish();

        $this->assertSame(PackagePublisher::REPLACED, $results['public/vendor/pkg/js/global.js']);
        $this->assertFileEquals($this->package.'/resources/js/global.js', $this->project.'/public/vendor/pkg/js/global.js');
        $this->assertFileDoesNotExist($this->project.'/public/vendor/pkg/js/global.js.pkgnew');
    }

    public function test_a_script_gone_from_the_package_is_removed(): void
    {
        $this->putPackage('resources/js/global.js', "console.log(1);\n");
        $this->putPackage('resources/js/old.js', "console.log(2);\n");
        $this->publisher()->publish();
        unlink($this->package.'/resources/js/old.js');

        $results = $this->publisher()->publish();

        $this->assertSame(['public/vendor/pkg/js/old.js' => PackagePublisher::REMOVED], $results);
        $this->assertFileDoesNotExist($this->project.'/public/vendor/pkg/js/old.js');
        $this->assertFileExists($this->project.'/public/vendor/pkg/js/global.js');
    }

    public function test_comments_are_dropped_from_published_styles(): void
    {
        $this->putPackage('resources/css/global.css', "/*\n * 全体の見た目。\n */\n\n\n/* 見本の文字 */\n::placeholder {\n    opacity: 0.5; /* 薄く */\n}\n");

        $this->publisher()->publish();

        $this->assertSame("::placeholder {\n    opacity: 0.5;\n}\n", file_get_contents($this->project.'/public/vendor/pkg/css/global.css'));
    }

    public function test_comments_on_their_own_lines_are_dropped_from_published_scripts(): void
    {
        $this->putPackage('resources/js/global.js', implode("\n", [
            '/**',
            ' * 全画面の動き。Neobit\\Core と対応している。',
            ' */',
            '',
            '// 送り先',
            "const url = 'https://example.com/a//b';",
            '',
            '',
            '    /* 1行で閉じるコメント */',
            'function run() {',
            '    // 中の行のコメント',
            "    return url + '/*';",
            '}',
            '',
        ]));

        $this->publisher()->publish();

        // 文字列の中の「//」「/*」は残す
        $this->assertSame(
            "const url = 'https://example.com/a//b';\n\nfunction run() {\n    return url + '/*';\n}\n",
            file_get_contents($this->project.'/public/vendor/pkg/js/global.js'),
        );

        // 写しがコメントを落としたものと同じなら、書き直さない
        $this->assertSame([], $this->publisher()->publish());
    }

    public function test_scripts_go_to_the_given_public_directory(): void
    {
        $this->putPackage('resources/js/global.js', "console.log(1);\n");
        $public = dirname($this->package).'/public_html';

        (new PackagePublisher($this->project, $this->package, $public))->publish();

        $this->assertFileExists($public.'/vendor/pkg/js/global.js');
        $this->assertDirectoryDoesNotExist($this->project.'/public');
    }

    public function test_a_broken_record_stops_publishing(): void
    {
        // 空とみなすと、手を入れたかどうかを判断できず、全部に.pkgnewを置いてしまう
        $this->putProject('neobit-publish.json', '{壊れている');

        $this->expectException(RuntimeException::class);
        $this->publisher()->publish();
    }

    public function test_diff_shows_the_changed_lines_with_context(): void
    {
        $old = implode("\n", ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'])."\n";
        $new = implode("\n", ['1', '2', '3', '4', '5', 'six', '7', '8', '9', '10', '11'])."\n";
        $this->putProject('config/neobit.php', $old);
        $this->putProject('config/neobit.php.pkgnew', $new);

        $this->assertSame(implode("\n", [
            '--- config/neobit.php',
            '+++ config/neobit.php.pkgnew',
            '@@ -3,8 +3,9 @@',
            ' 3',
            ' 4',
            ' 5',
            '-6',
            '+six',
            ' 7',
            ' 8',
            ' 9',
            ' 10',
            '+11',
        ])."\n", $this->publisher()->diff('config/neobit.php.pkgnew'));
    }

    public function test_diff_splits_distant_changes_into_hunks(): void
    {
        $old = implode("\n", range(1, 20))."\n";
        $new = implode("\n", ['x', ...range(2, 19), 'y'])."\n";
        $this->putProject('config/neobit.php', $old);
        $this->putProject('config/neobit.php.pkgnew', $new);

        $diff = $this->publisher()->diff('config/neobit.php.pkgnew');

        $this->assertStringContainsString("@@ -1,4 +1,4 @@\n-1\n+x\n 2\n 3\n 4\n", $diff);
        $this->assertStringContainsString("@@ -17,4 +17,4 @@\n 17\n 18\n 19\n-20\n+y\n", $diff);
    }

    public function test_diff_of_the_same_content_is_empty(): void
    {
        $this->putProject('config/neobit.php', "a\r\nb\r\n");
        $this->putProject('config/neobit.php.pkgnew', "a\nb\n");

        $this->assertSame('', $this->publisher()->diff('config/neobit.php.pkgnew'));
    }

    public function test_command_publishes_and_guides_to_diff(): void
    {
        $this->putProject('config/neobit.php', "<?php\n\nreturn ['a' => 2];\n");

        $this->artisan('neobit:publish')
            ->expectsOutputToContain('resources/mail-templates/notice.blade.php')
            ->expectsOutputToContain('config/neobit.php.pkgnew')
            ->expectsOutputToContain('neobit:publish --diff')
            ->assertSuccessful();

        $this->artisan('neobit:publish')
            ->expectsOutputToContain('前に写したときから変わっていません')
            ->assertSuccessful();
    }

    public function test_command_status_and_diff(): void
    {
        $this->artisan('neobit:publish --status')
            ->expectsOutputToContain('見比べ待ちの .pkgnew はありません')
            ->assertSuccessful();

        $this->putProject('resources/mail-templates/notice.blade.php', "Subject: お知らせ\n\n<p>案件の本文</p>\n");
        $this->publisher()->publish();

        $this->artisan('neobit:publish --status')
            ->expectsOutputToContain('resources/mail-templates/notice.blade.php.pkgnew')
            ->assertSuccessful();

        // テンプレートのタグも、色の指定と読み違えずにそのまま出る
        $this->artisan('neobit:publish --diff')
            ->expectsOutputToContain('-<p>案件の本文</p>')
            ->expectsOutputToContain('+<p>本文</p>')
            ->assertSuccessful();
    }

    private function publisher(): PackagePublisher
    {
        return new PackagePublisher($this->project, $this->package);
    }

    /** 記録（説明を除く） */
    private function record(): array
    {
        $record = json_decode(file_get_contents($this->project.'/neobit-publish.json'), true);
        unset($record['_']);

        return $record;
    }

    private function putPackage(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($this->package.'/'.$path));
        file_put_contents($this->package.'/'.$path, $content);
    }

    private function putProject(string $path, string $content): void
    {
        File::ensureDirectoryExists(dirname($this->project.'/'.$path));
        file_put_contents($this->project.'/'.$path, $content);
    }
}
