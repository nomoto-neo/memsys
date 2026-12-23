<?php

namespace Neobit\Core\Http;

use Neobit\Core\Security\Gatekeeper;

/**
 * 公開ディレクトリに実在するHTMLと古いPHPを、Laravelを起動せずに返す仕組み。
 * デザイナーが作った.htmlや、古い作りの.php（contact/index.phpなど）に、静的なページと同じくらいの軽さで応えるため。
 *
 * ■ 流れ
 * public/.htaccessが、.html・.htm・.shtml・.phpとディレクトリのURLを入口のindex.phpに回す。入口は、見張り（gatekeeper.php）の
 * 判断の後、Composerを読む前にこのファイルをrequireして、serve()を呼ぶ。当たるファイルが無ければ、Laravelに渡す。
 * 当たる順は、見張りの判断の後、実在するファイル → リダイレクト（ApplyRedirects） → Laravelのルート。
 * IPブロックとメンテナンス中の画面は見張りが先に判断するので、実在するファイルにも掛かる。
 *
 * ■ Laravelに頼らない
 * Composerを読む前に動くので、Laravelの関数・クラスは使わない（Neobit\Core\Security\Gatekeeperと同じ）。
 * 管理画面のURLは、見張りが読んだ状態から受け取る。
 *
 * ■ 返すもの
 * - .html・.htm・.shtmlは中身。charsetは付けず、ページのmetaに任せる。Shift_JISのページもあるため。変わっていなければ304
 * - その中のSSIの#include（virtual・file）は展開してから返す。共通のヘッダー・フッターを読み込む古いページのため。
 *   ほかのSSIの命令は書かれたまま残す。読み込めるのは静的なファイルだけで、.phpなどは動かさず、読み込みもしない
 * - .phpは、入口のindex.phpがグローバルの場所でrequireする。global $db;などのグローバル変数を当てにした書き方も、
 *   そのまま動かすため
 * - ディレクトリのURLは、中のindex.html・index.htm・index.shtml・index.phpの順に最初にあるもの。末尾の/が無ければ、付けたURLへ301。
 *   ページの中の相対のリンクを正しく解くため。中にindexが無ければLaravelに渡す
 * - どれにも守りのヘッダー（Gatekeeper::SECURITY_HEADERS）を付ける
 *
 * ■ 返さないもの（Laravelに渡す）
 * - トップページ（/）。Laravelのトップページの画面にするため
 * - 公開ディレクトリの外と、.で始まる名前（..を含む）
 * - 入口のindex.php
 * - 公開のアップロードの置き場所（storage）と、フレームワークのJS・CSSの置き場所（vendor）の下。アップロードされた.phpを動かさないためと、
 *   JS・CSSだけの置き場所でページを探さないため
 * - 管理画面のURLの下
 * - Laravelの本体を公開ディレクトリの中に置くサーバー（app/system/）では、本体の中
 *
 * ■ 見張りの状態が無いとき
 * 当たるファイルがあっても返さず、503にする。IPブロックもメンテナンス中かも分からないまま、ページを見せないため。
 * 直し方はPHPのエラーログに書く。Laravelの画面を1回開けば、Laravelの側が状態を書き出し直す。
 */
class PublicFiles
{
    // ---- 返すファイル ----

    /** 返すファイルの拡張子 */
    private const PAGE_EXTENSIONS = ['html', 'htm', 'shtml', 'php'];

    /** ディレクトリのURLで返すファイル。先に書いたものを優先する */
    private const INDEX_FILES = ['index.html', 'index.htm', 'index.shtml', 'index.php'];

    /** 公開ディレクトリの直下で、中を返さないディレクトリ */
    private const EXCLUDE = ['storage', 'vendor'];

    // ---- SSIの#include ----

    /** #includeの命令。#の後の空白は、Apacheと同じく問わない */
    private const INCLUDE_PATTERN = '/<!--#\s*include\s(.*?)-->/is';

    /** 命令の中の属性。値は"・'で囲むか、囲まずに書く */
    private const INCLUDE_ATTRIBUTE_PATTERN = '/\b(virtual|file)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/i';

    /** 読み込めるファイルの拡張子。静的なファイルだけにし、.phpなどを動かしたり中身を見せたりしない */
    private const INCLUDE_EXTENSIONS = ['html', 'htm', 'shtml', 'inc', 'txt'];

    /** 入れ子の深さの上限。読み込みが止まらなくならないようにするため */
    private const MAX_INCLUDE_DEPTH = 10;

    /** 読み込めなかった命令の場所に入れる文。Apacheの既定と同じ */
    private const INCLUDE_ERROR = '[an error occurred while processing this directive]';

    /** 読み込めなかった理由ごとの、PHPのエラーログの文 */
    private const INCLUDE_LOG_REASONS = [
        'extension' => '読み込めるのは html・htm・shtml・inc・txt のファイルだけです。',
        'missing' => 'ファイルが無いか、読み込めない場所です。',
        'file_path' => 'file には、そのページのディレクトリより下の場所だけを書けます。',
        'depth' => '入れ子が10段を超えています。',
        'loop' => '自分自身を読み込んでいます。',
    ];

    // ---- 何を返すか（find()の答え） ----

    /** HTMLの中身を返す */
    public const HTML = 'html';

    /** 古い.phpを動かす */
    public const SCRIPT = 'script';

    /** 末尾に/を付けたURLへ移す */
    public const ADD_SLASH = 'add_slash';

    // ---- 見張りの状態が無いとき ----

    /** 訪問者への応答の本文。中のことは書かない */
    private const UNAVAILABLE_BODY = 'Service Unavailable';

    /** PHPのエラーログに書く直し方 */
    private const UNAVAILABLE_LOG = '入口の見張りの状態（storage/app/gatekeeper/state.json）が無いため、公開ディレクトリのファイルを返せません。php artisan neobit:gatekeeper --export を実行してください。';

    /**
     * 入口のindex.phpから、見張りの後に呼ぶ。URLに当たる実在するファイルを、Laravelを起動せずに返す。
     * HTMLと移す応答は、送って終わる。古い.phpは、動かす準備をしてからパスを返し、入口がrequireする。
     * 当たるファイルが無ければ、何もせずにnullを返し、入口がLaravelに渡す。
     */
    public static function serve(string $publicDir, string $baseDir): ?string
    {
        $state = class_exists(Gatekeeper::class, false) ? Gatekeeper::state() : null;
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $uriPath = (string) parse_url($requestUri, PHP_URL_PATH);
        $found = self::find(rawurldecode($uriPath), $publicDir, $baseDir, (string) ($state['admin_path'] ?? ''));
        if ($found === null) {
            return null;
        }

        // 見張りの状態が無ければ、止めるべき人か分からないので返さない
        if ($state === null) {
            error_log(self::UNAVAILABLE_LOG);
            http_response_code(503);
            header('Content-Type: text/plain; charset=UTF-8');
            echo self::UNAVAILABLE_BODY;
            exit;
        }

        Gatekeeper::sendSecurityHeaders($state);
        [$kind, $file] = $found;

        // ディレクトリのURLに/を付けて移す。クエリは引き継ぐ。移す先はこのサイトの中なので、パスだけで書く
        if ($kind === self::ADD_SLASH) {
            $query = parse_url($requestUri, PHP_URL_QUERY);
            http_response_code(301);
            header('Location: '.$uriPath.'/'.($query !== null && $query !== '' ? '?'.$query : ''));
            exit;
        }

        // HTMLは、SSIの#includeを展開して返す。PHPが足すcharsetを止め、ページのmetaのとおりに読ませる
        if ($kind === self::HTML) {
            [$contents, $modified] = self::expandIncludes($file, $publicDir, $baseDir, (string) $state['admin_path']);
            ini_set('default_charset', '');
            header('Content-Type: text/html');
            header('Last-Modified: '.gmdate('D, d M Y H:i:s', $modified).' GMT');
            if (self::isNotModified($modified, $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? null)) {
                http_response_code(304);
                exit;
            }
            echo $contents;
            exit;
        }

        // 古い.phpは、Apacheが直接動かしたときと同じく、作業のディレクトリと、動いているファイルの名前をそのファイルにする。
        // actionに$_SERVER['PHP_SELF']を書いた、自分へ送るフォームのため
        chdir(dirname($file));
        $_SERVER['SCRIPT_FILENAME'] = $file;
        $_SERVER['SCRIPT_NAME'] = str_replace('\\', '/', substr($file, strlen((string) realpath($publicDir))));
        $_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];

        return $file;
    }

    /**
     * URLのパス（%の符号を戻した形）に当たる、返すもの。[HTML・SCRIPT・ADD_SLASHのどれか, ファイルの絶対パス]。
     * ADD_SLASHのときはファイルのパスがnull。返すものが無ければnull。
     *
     * @return array{0: string, 1: ?string}|null
     */
    public static function find(string $path, string $publicDir, string $baseDir, string $adminPath): ?array
    {
        // トップページと管理画面のURLの下は、Laravelの画面だけ
        $relative = trim($path, '/');
        if ($relative === '' || self::isUnderAdmin($relative, $adminPath)) {
            return null;
        }

        $target = self::locate($relative, $publicDir, $baseDir);
        if ($target === null) {
            return null;
        }

        // ディレクトリなら、その中のindex。末尾の/が無ければ、付けたURLへ移す
        if (is_dir($target)) {
            $index = null;
            foreach (self::INDEX_FILES as $name) {
                if (is_file($target.DIRECTORY_SEPARATOR.$name)) {
                    $index = $target.DIRECTORY_SEPARATOR.$name;
                    break;
                }
            }
            if ($index === null) {
                return null;
            }
            if (! str_ends_with($path, '/')) {
                return [self::ADD_SLASH, null];
            }
            $target = $index;
        } elseif (str_ends_with($path, '/')) {
            // ファイルなのに末尾の/があれば、Laravelに渡す。ApplyRedirectsが/を外したURLへ移す
            return null;
        }

        // 返す拡張子のファイルだけ。入口のindex.phpは返さない
        $extension = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        if (! is_file($target) || ! in_array($extension, self::PAGE_EXTENSIONS, true)) {
            return null;
        }
        if ($target === realpath($publicDir.DIRECTORY_SEPARATOR.'index.php')) {
            return null;
        }

        return [$extension === 'php' ? self::SCRIPT : self::HTML, $target];
    }

    /**
     * HTMLのファイルの中身を、SSIの#includeを展開して返す。[展開した中身, 一番新しい更新の日時]。
     * 更新の日時は、ページと読み込んだファイルのうち一番新しいもの。共通の部分だけを直したときも、古い表示を残さないため。
     * 命令が無ければ、中身はそのまま。
     *
     * @return array{0: string, 1: int}
     */
    public static function expandIncludes(string $file, string $publicDir, string $baseDir, string $adminPath): array
    {
        // 輪を見分けられるよう、読み込む先と同じく実際のパスにそろえる
        $file = (string) realpath($file);
        $modified = (int) filemtime($file);
        $contents = self::expandFile($file, [$file], $publicDir, $baseDir, $adminPath, $modified);

        return [$contents, $modified];
    }

    /** ブラウザの持っているものが、ページの更新の日時より新しいか同じなら、送らずに304でよい */
    public static function isNotModified(int $modified, ?string $ifModifiedSince): bool
    {
        $since = $ifModifiedSince === null ? false : strtotime($ifModifiedSince);

        return $since !== false && $modified <= $since;
    }

    /**
     * 1つのファイルの中身の#includeを展開する。読み込んだファイルの中も、同じく展開する。
     * $chainは、今展開しているファイルの並び（ページが先頭）。輪と入れ子の深さを見るため。
     *
     * @param  list<string>  $chain
     */
    private static function expandFile(string $file, array $chain, string $publicDir, string $baseDir, string $adminPath, int &$modified): string
    {
        $contents = (string) file_get_contents($file);
        if (! str_contains($contents, '<!--#')) {
            return $contents;
        }
        $fileUrl = str_replace('\\', '/', substr($file, strlen((string) realpath($publicDir))));

        return (string) preg_replace_callback(self::INCLUDE_PATTERN, function (array $directive) use ($fileUrl, $chain, $publicDir, $baseDir, $adminPath, &$modified): string {
            // virtual・fileの無い命令は、書かれたまま残す
            if (preg_match_all(self::INCLUDE_ATTRIBUTE_PATTERN, $directive[1], $attributes, PREG_SET_ORDER) === 0) {
                return $directive[0];
            }

            // 属性ごとに、前から順に読み込む
            $expanded = '';
            foreach ($attributes as $attribute) {
                $name = strtolower($attribute[1]);
                $value = ($attribute[2] ?? '').($attribute[3] ?? '').($attribute[4] ?? '');
                [$target, $reason] = self::includeTarget($name, $value, $fileUrl, $publicDir, $baseDir, $adminPath);

                // 輪と、深すぎる入れ子は読み込まない
                if ($target !== null && in_array($target, $chain, true)) {
                    [$target, $reason] = [null, 'loop'];
                } elseif ($target !== null && count($chain) > self::MAX_INCLUDE_DEPTH) {
                    [$target, $reason] = [null, 'depth'];
                }

                // 読み込めなければ、Apacheと同じ文を入れ、直し方をPHPのエラーログに書く
                if ($target === null) {
                    error_log('SSI の #include を展開できません（'.$fileUrl.' の '.$name.'="'.$value.'"）。'.self::INCLUDE_LOG_REASONS[$reason]);
                    $expanded .= self::INCLUDE_ERROR;

                    continue;
                }

                $modified = max($modified, (int) filemtime($target));
                $expanded .= self::expandFile($target, [...$chain, $target], $publicDir, $baseDir, $adminPath, $modified);
            }

            return $expanded;
        }, $contents);
    }

    /**
     * #includeの属性に当たる、読み込むファイルの絶対パス。[パス, null]か、読み込めなければ[null, 理由]。
     * virtualはURLのパスとして、命令を書いたファイルのURLから解く。fileは、命令を書いたファイルのディレクトリより下だけ。
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function includeTarget(string $name, string $value, string $fileUrl, string $publicDir, string $baseDir, string $adminPath): array
    {
        $directory = rtrim(dirname($fileUrl), '/');

        // virtualは、クエリを捨て、%の符号を戻す。/で始まらなければ、そのファイルのURLのディレクトリから
        if ($name === 'virtual') {
            $path = rawurldecode((string) strstr($value.'?', '?', true));
            if (! str_starts_with($path, '/')) {
                $path = $directory.'/'.$path;
            }
        } else {
            // fileは、Apacheと同じく、/で始まるものと..を含むものを断る
            if (str_starts_with($value, '/') || in_array('..', explode('/', $value), true)) {
                return [null, 'file_path'];
            }
            $path = $directory.'/'.$value;
        }

        // .と..を解く。公開ディレクトリより上に出れば読み込まない
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    return [null, 'missing'];
                }
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }
        $relative = implode('/', $segments);

        // 返さない場所と、管理画面のURLの下は読み込まない
        $target = self::isUnderAdmin($relative, $adminPath) ? null : self::locate($relative, $publicDir, $baseDir);
        if ($target === null || ! is_file($target)) {
            return [null, 'missing'];
        }

        // 静的なファイルだけ
        if (! in_array(strtolower(pathinfo($target, PATHINFO_EXTENSION)), self::INCLUDE_EXTENSIONS, true)) {
            return [null, 'extension'];
        }

        return [$target, null];
    }

    /** 公開ディレクトリからの相対のパスが、管理画面のURLか、その下か */
    private static function isUnderAdmin(string $relative, string $adminPath): bool
    {
        $admin = trim($adminPath, '/');

        return $admin !== '' && ($relative === $admin || str_starts_with($relative, $admin.'/'));
    }

    /** 公開ディレクトリからの相対のパスに当たる、実在するものの絶対パス。返さない場所ならnull */
    private static function locate(string $relative, string $publicDir, string $baseDir): ?string
    {
        // .で始まる名前（..を含む）と、中を返さないディレクトリは見ない
        $segments = explode('/', $relative);
        foreach ($segments as $segment) {
            if (str_starts_with($segment, '.')) {
                return null;
            }
        }
        if (in_array($segments[0], self::EXCLUDE, true)) {
            return null;
        }

        // 公開ディレクトリの中にあるものだけ。シンボリックリンクで外へ出るものも返さない
        $public = realpath($publicDir);
        $target = realpath($publicDir.DIRECTORY_SEPARATOR.$relative);
        if ($public === false || $target === false) {
            return null;
        }
        if ($target !== $public && ! str_starts_with($target, $public.DIRECTORY_SEPARATOR)) {
            return null;
        }

        // Laravelの本体を公開ディレクトリの中に置くサーバーでは、本体の中を返さない
        $base = realpath($baseDir);
        if ($base !== false && str_starts_with($base, $public.DIRECTORY_SEPARATOR) && str_starts_with($target.DIRECTORY_SEPARATOR, $base.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $target;
    }
}
