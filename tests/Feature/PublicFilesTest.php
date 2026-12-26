<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * 公開ディレクトリに実在するHTMLと古いPHPを、Laravelを起動せずに返す（Neobit\Core\Http\PublicFiles::serve()）。
 * 送るヘッダーとexitは、テストの中では確かめられないので、PHPの組み込みのサーバーを起こして、実際の応答を見る。
 * 入口は、public/index.phpと同じ順（見張り → serve() → Laravel）で動く小さなものを置く。Laravelに渡るときは「LARAVEL」と返す。
 */
class PublicFilesTest extends TestCase
{
    /** 一時のプロジェクトのディレクトリ。中のpublicを公開ディレクトリにする */
    private string $base;

    /** 組み込みのサーバーのプロセスと、待ち受けの場所 */
    private $server = null;

    private string $origin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = str_replace('\\', '/', sys_get_temp_dir()).'/public-files-feature-'.uniqid();
        $core = str_replace('\\', '/', dirname(__DIR__, 2)).'/packages/neobit/core';

        // public/index.phpと同じ順の入口。古い.phpは、入口と同じグローバルの場所で動く
        $entry = <<<PHP
            <?php
            define('NEOBIT_GATEKEEPER_STATE', __DIR__.'/../storage/app/gatekeeper/state.json');
            require '{$core}/gatekeeper.php';
            require '{$core}/src/Http/PublicFiles.php';
            \$neobitPublicScript = Neobit\\Core\\Http\\PublicFiles::serve(__DIR__, dirname(__DIR__));
            if (\$neobitPublicScript !== null) {
                require \$neobitPublicScript;

                return;
            }
            echo 'LARAVEL';
            PHP;

        foreach ([
            'public/index.php' => $entry,
            'public/page.html' => '<p>ページ</p>',
            'public/about/index.html' => '<p>会社案内</p>',
            'public/inquiry/index.php' => '<?php $greeting = "グローバル"; function greeting() { global $greeting; return $greeting; } '
                .'echo $_SERVER["PHP_SELF"], "|", $_SERVER["SCRIPT_NAME"], "|", basename(getcwd()), "|", greeting(), "|", $_POST["name"] ?? "";',
            'public/empty/note.txt' => 'text',
            'public/vendor/page.html' => '<p>vendor</p>',
            'public/app/admin/page.html' => '<p>管理画面の下</p>',
        ] as $path => $content) {
            @mkdir(dirname($this->base.'/'.$path), 0777, true);
            file_put_contents($this->base.'/'.$path, $content);
        }
        $this->writeState();
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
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

    /** 見張りの状態を書く。何も止めず、どちらも制限しない形に、$overridesを重ねる。nullなら消す */
    private function writeState(?array $overrides = []): void
    {
        $file = $this->base.'/storage/app/gatekeeper/state.json';
        if ($overrides === null) {
            @unlink($file);

            return;
        }

        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, json_encode($overrides + [
            'blocks' => [],
            'site' => ['restricted' => false, 'ips' => []],
            'admin' => ['restricted' => false, 'ips' => []],
            'admin_path' => 'app/admin',
            'site_except' => ['up', 'app/admin', 'app/admin/*'],
            'trusted_proxies' => [],
        ]));
    }

    /** 組み込みのサーバーを、空いている場所で起こす。入口を、どのURLでも動く道案内のスクリプトにする */
    private function startServer(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($probe, false);
        fclose($probe);
        $this->origin = 'http://'.$address;

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $this->server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', $this->base.'/public', $this->base.'/public/index.php'],
            [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            $this->base.'/public',
        );

        // 待ち受けを始めるまで待つ
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', (int) substr($address, strrpos($address, ':') + 1), $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100_000);
        }
        throw new RuntimeException('組み込みのサーバーが起きませんでした。');
    }

    /**
     * 要求を送り、[ステータス, 名前を小文字にしたヘッダー, 本文]を返す。移す応答は追わない
     *
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    private function request(string $uri, string $method = 'GET', array $headers = [], string $body = ''): array
    {
        if ($this->server === null) {
            $this->startServer();
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => $body,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $content = (string) file_get_contents($this->origin.$uri, false, $context);

        $status = 0;
        $parsed = [];
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $matches)) {
                $status = (int) $matches[1];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parsed[strtolower(trim($name))] = trim($value);
            }
        }

        return [$status, $parsed, $content];
    }

    public function test_html_is_returned_without_laravel(): void
    {
        [$status, $headers, $body] = $this->request('/page.html');

        // 中身はそのまま。charsetは付けず、ページのmetaに任せる。守りのヘッダーが付く
        $this->assertSame([200, '<p>ページ</p>'], [$status, $body]);
        $this->assertSame('text/html', $headers['content-type']);
        $this->assertSame('SAMEORIGIN', $headers['x-frame-options']);
        $this->assertSame('nosniff', $headers['x-content-type-options']);
        $this->assertSame('strict-origin-when-cross-origin', $headers['referrer-policy']);
        $this->assertArrayNotHasKey('strict-transport-security', $headers);

        // 変わっていなければ304
        [$status] = $this->request('/page.html', headers: ['If-Modified-Since: '.$headers['last-modified']]);
        $this->assertSame(304, $status);
    }

    public function test_directory_urls_get_a_trailing_slash_and_the_index(): void
    {
        // 末尾の/が無ければ、クエリを引き継いで付けたURLへ移す
        [$status, $headers] = $this->request('/about?x=1');
        $this->assertSame([301, '/about/?x=1'], [$status, $headers['location']]);

        [$status, , $body] = $this->request('/about/');
        $this->assertSame([200, '<p>会社案内</p>'], [$status, $body]);
    }

    public function test_ssi_includes_are_expanded_with_the_newest_time(): void
    {
        // 共通の部分は、ページより新しい
        foreach ([
            'public/inc/header.html' => ['<header>ロゴ</header>', 1_800_000_200],
            'public/inc/counter.php' => ['<?php echo "動いた";', 1_800_000_300],
            'public/ssi/index.shtml' => ['<!--#include virtual="/inc/header.html" --><main>本文</main><!--#include virtual="/inc/counter.php" -->', 1_800_000_100],
        ] as $path => [$content, $modified]) {
            @mkdir(dirname($this->base.'/'.$path), 0777, true);
            file_put_contents($this->base.'/'.$path, $content);
            touch($this->base.'/'.$path, $modified);
        }

        // 展開して返す。.phpは動かさない。更新の日時は、読み込んだ共通の部分のもの
        [$status, $headers, $body] = $this->request('/ssi/');
        $this->assertSame([200, '<header>ロゴ</header><main>本文</main>[an error occurred while processing this directive]'], [$status, $body]);
        $this->assertSame('text/html', $headers['content-type']);
        $this->assertSame(gmdate('D, d M Y H:i:s', 1_800_000_200).' GMT', $headers['last-modified']);

        // 変わっていなければ304。共通の部分を直せば、また中身を返す
        [$status] = $this->request('/ssi/', headers: ['If-Modified-Since: '.$headers['last-modified']]);
        $this->assertSame(304, $status);
        touch($this->base.'/public/inc/header.html', 1_800_000_400);
        clearstatcache();
        [$status] = $this->request('/ssi/', headers: ['If-Modified-Since: '.$headers['last-modified']]);
        $this->assertSame(200, $status);
    }

    public function test_php_runs_where_apache_would(): void
    {
        // 作業のディレクトリと名前はそのファイル。グローバル変数も使え、POSTも受ける
        [$status, $headers, $body] = $this->request('/inquiry/', 'POST', ['Content-Type: application/x-www-form-urlencoded'], 'name=taro');

        $this->assertSame(200, $status);
        $this->assertSame('/inquiry/index.php|/inquiry/index.php|inquiry|グローバル|taro', $body);
        $this->assertSame('SAMEORIGIN', $headers['x-frame-options']);
    }

    public function test_other_urls_are_left_to_laravel(): void
    {
        foreach (['/', '/missing.html', '/empty/', '/page.html/', '/vendor/page.html', '/app/admin/page.html', '/news'] as $uri) {
            [$status, , $body] = $this->request($uri);
            $this->assertSame([200, 'LARAVEL'], [$status, $body], $uri);
        }
    }

    public function test_urls_with_the_entry_name_are_not_accepted(): void
    {
        // 後ろにパスが付いたURLは、Laravelに渡さずに404。止めた応答にも守りのヘッダーが付く
        foreach (['/index.php/news', '/index%2ephp/news', '/index.php/app/admin/login'] as $uri) {
            [$status, $headers, $body] = $this->request($uri);
            $this->assertSame([404, 'Not Found'], [$status, $body], $uri);
            $this->assertSame('SAMEORIGIN', $headers['x-frame-options']);
        }

        // 入口だけのURLは、クエリを引き継いで/へ移す。フォームの送信は移さない
        [$status, $headers] = $this->request('/index.php?x=1');
        $this->assertSame([301, '/?x=1'], [$status, $headers['location']]);
        [$status, $headers] = $this->request('/index.php');
        $this->assertSame([301, '/'], [$status, $headers['location']]);
        [$status, , $body] = $this->request('/index.php', 'POST');
        $this->assertSame([200, 'LARAVEL'], [$status, $body]);

        // メンテナンス中は、移さずに止める
        $this->writeState(['site' => ['restricted' => true, 'ips' => []]]);
        [$status] = $this->request('/index.php');
        $this->assertSame(503, $status);

        // 見張りの状態が無くても、後ろにパスが付いたURLは止める
        $this->writeState(null);
        [$status] = $this->request('/index.php/news');
        $this->assertSame(404, $status);
    }

    public function test_gatekeeper_stops_files_before_they_are_returned(): void
    {
        // メンテナンス中は、実在するファイルも止める。止めた応答にも守りのヘッダーが付く
        $this->writeState(['site' => ['restricted' => true, 'ips' => []]]);
        [$status, $headers, $body] = $this->request('/page.html');
        $this->assertSame([503, 'Service Unavailable'], [$status, $body]);
        $this->assertSame('SAMEORIGIN', $headers['x-frame-options']);

        // 止めているIPアドレスには404
        $this->writeState(['blocks' => [['127.0.0.1', null]]]);
        [$status] = $this->request('/page.html');
        $this->assertSame(404, $status);
    }

    public function test_files_are_not_returned_without_the_state(): void
    {
        $this->writeState(null);

        // 止めるべき人か分からないので、ファイルは返さない。中のことは書かない
        [$status, , $body] = $this->request('/page.html');
        $this->assertSame([503, 'Service Unavailable'], [$status, $body]);

        // ファイルの無いURLは、Laravelに渡す。Laravelが状態を書き出し直す
        [$status, , $body] = $this->request('/missing.html');
        $this->assertSame([200, 'LARAVEL'], [$status, $body]);
    }
}
