<?php

namespace Neobit\Core\Operations;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Finder\Finder;
use Throwable;

/**
 * 画面（Blade）を、元のファイルが変わったときに作り直す。デザイナーが送った後に、シェルでview:cacheを流さずに
 * 済むようにする。neobit:rebuildコマンドが、コードを更新する利用者（devapp）のcrontabから毎分呼ぶ。
 * コンパイル済みの画面をWebの利用者（apache）に書かせない守りは、そのまま保つ。
 * view:cacheを毎分流さないのは、変わっていなくても全部を消してから作り直すので、作り直している間に開いた画面が
 * エラーになるため。
 *
 * ■ 変わったかどうか
 * 元のファイルの一覧（パス・大きさ・日時）からしるし（ハッシュ値）を作り、前に作り直したときのしるし
 * （STATE_FILE）と比べる。足した・直した・消した・名前を変えた、のどれでも変わる。
 * 初めて動いたとき（しるしの記録が無いとき）は、作り直さずにしるしだけを記録する。送った後の手順で作り直しは済んでいるため。
 * 変わったかどうかに関係なく作り直したいときは、run()に$forceを渡す（neobit:rebuild --force）。
 *
 * ■ 作り直し方
 * 登録された画面の場所（view:cacheと同じ）の全部のBladeを、仮のディレクトリ（bootstrap/cache/views_next）に
 * コンパイルし、できあがったらbootstrap/cache/viewsと入れ替える。今の置き場所で作り直すと、中身の変わらない画面で
 * コンパイラが日時を更新しようとし（touch()）、持ち主でない利用者が作ったファイルでは失敗するため。
 * 元のファイルが無くなった画面のコンパイル済みファイルは、新しい置き場所に作られないので残らない。
 * 送ってから作り直すまでの間は、サーバーのconfig('view.check_cache_timestamps')をfalseにして、前の画面を出す。
 *
 * ■ 失敗したとき
 * 入れ替えずに前のものを残し、エラーのログに書く（エラーの通知のメールで届く）。しるしは記録するので、
 * 元のファイルがまた変わるまでは作り直さない。毎分失敗し続けないため。
 */
final class ViewRebuilder
{
    // ---- 置き場所 ----

    /** しるしの記録（basePathの下）。Webの利用者には書かせない */
    private const STATE_FILE = 'bootstrap/cache/rebuild.json';

    /**
     * 同時に動かないよう押さえる、ロックのファイル（basePathの下）。改ざん監視も、確かめている間これを押さえる。
     * 作り直しの途中の仮のディレクトリを、増えたファイルとして拾わないため
     */
    public const LOCK_FILE = 'bootstrap/cache/rebuild.lock';

    /** 画面の仮の置き場所と、入れ替えるときに前のものを一時的に置く名前（コンパイル済みの画面の置き場所の後ろに付ける） */
    private const VIEWS_NEXT_SUFFIX = '_next';

    private const VIEWS_OLD_SUFFIX = '_old';

    // ---- やり直し ----

    /**
     * ディレクトリの名前の変更を、つかまれていて失敗したときにやり直す回数と、間に待つマイクロ秒。合わせて5秒まで待つ。
     * Windowsの手元では、つかまれている間が1秒を超えることがあるため
     */
    private const MOVE_TRIES = 25;

    private const MOVE_WAIT_MICROSECONDS = 200000;

    // ---- 権限 ----

    /**
     * 作り直した画面の置き場所の権限。set_permissions.shと同じく、持ち主とグループが読み書きでき、setgidを付け、
     * ほかの利用者は触れない形にする。既定のACLがあるディレクトリでは、作るときの0755がACLのmaskになり、
     * グループ（コードを更新する各自の利用者）がview:cacheを流せなくなるため
     */
    private const VIEWS_DIR_MODE = 02770;

    /** ロックのファイルのハンドル。押さえている間だけ持つ */
    private $lockHandle = null;

    public function __construct(
        private readonly string $basePath,
    ) {
    }

    /** 同時に動かないよう、ロックのファイルを押さえる。前の回が押さえていればfalse */
    public function lock(): bool
    {
        $handle = fopen($this->basePath.'/'.self::LOCK_FILE, 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle !== false) {
                fclose($handle);
            }

            return false;
        }
        $this->lockHandle = $handle;

        return true;
    }

    /** 押さえたロックのファイルを離す */
    public function unlock(): void
    {
        if ($this->lockHandle !== null) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
            $this->lockHandle = null;
        }
    }

    /**
     * 画面が変わっていれば作り直し、行ったことを返す。何も変わっていなければ空。
     * $forceなら、変わったかどうかに関係なく作り直す。
     *
     * 返す1件の中身：
     * - kind     first（しるしの記録）・views（画面）
     * - ok       うまくいったか
     * - message  行ったことの文。ログにも同じ文を書く
     *
     * @return list<array{kind: string, ok: bool, message: string}>
     */
    public function run(bool $force = false): array
    {
        $current = ['views' => $this->signature($this->viewPaths(), ['blade.php'])];

        // 初めて動いたときは、しるしだけを記録する。作り直すよう言われたときは、そのまま作り直す
        $saved = $this->savedState();
        if ($saved === null && ! $force) {
            $this->saveState($current);

            return [$this->result('first', true, 'しるしを記録しました。次に元のファイルが変わったときから作り直します。')];
        }

        // 変わっていなければ何もしない
        if (! $force && $current['views'] === ($saved['views'] ?? null)) {
            return [];
        }

        // 失敗したときも記録する。元のファイルがまた変わるまでは作り直さない
        $done = [$this->rebuildViews()];
        $this->saveState($current);

        return $done;
    }

    /** run()が返す1件 */
    private function result(string $kind, bool $ok, string $message): array
    {
        return ['kind' => $kind, 'ok' => $ok, 'message' => $message];
    }

    /** 仮のディレクトリに全部の画面をコンパイルし、できあがったら入れ替える */
    private function rebuildViews(): array
    {
        $started = microtime(true);
        $count = 0;
        $compiled = (string) config('view.compiled');
        $next = $compiled.self::VIEWS_NEXT_SUFFIX;
        $old = $compiled.self::VIEWS_OLD_SUFFIX;

        try {
            // 前の回の残りを片付ける
            File::deleteDirectory($next);
            File::deleteDirectory($old);
            File::ensureDirectoryExists($next);
            chmod($next, self::VIEWS_DIR_MODE);

            // 登録済みのBladeの命令を持ったまま、置き場所だけを仮のディレクトリにしたコンパイラ
            $compiler = clone app('blade.compiler');
            (function () use ($next) {
                $this->cachePath = $next;
            })->call($compiler);

            foreach ($this->viewPaths() as $path) {
                foreach (Finder::create()->in($path)->exclude('vendor')->name('*.blade.php')->files() as $file) {
                    $compiler->compile($file->getRealPath());
                    $count++;
                }
            }

            // 置き場所の中の.gitignoreなど、コンパイル済みの画面でないファイルを写す
            foreach (File::files($compiled, true) as $file) {
                if ($file->getExtension() !== 'php') {
                    File::copy($file->getPathname(), $next.'/'.$file->getFilename());
                }
            }

            // 入れ替える。前のものは、名前を変えてから消す
            if (is_dir($compiled)) {
                $this->move($compiled, $old);
            }
            $this->move($next, $compiled);
            File::deleteDirectory($old);
        } catch (Throwable $e) {
            // 入れ替えの途中で止まったときは、前のものを戻す。仮のディレクトリは片付ける
            if (! is_dir($compiled) && is_dir($old)) {
                rename($old, $compiled);
            }
            File::deleteDirectory($next);
            $message = '画面の作り直しに失敗しました。直したBladeを確かめてください。（'.$e->getMessage().'）';
            Log::error($message);

            return $this->result('views', false, $message);
        }

        $message = '画面を作り直しました。（'.$count.'ファイル、'.round(microtime(true) - $started, 1).'秒）';
        Log::info($message);

        return $this->result('views', true, $message);
    }

    /**
     * 登録された画面の場所。view:cacheと同じく、アプリの場所と、名前付きの場所（neobit::など）。
     * ほかの場所の中にある場所は、重ねて数えないよう外す
     *
     * @return list<string>
     */
    private function viewPaths(): array
    {
        $finder = app('view')->getFinder();
        $paths = array_values(array_unique(array_merge($finder->getPaths(), array_merge(...array_values($finder->getHints() ?: [[]])))));
        $paths = array_values(array_filter($paths, 'is_dir'));

        return array_values(array_filter($paths, function (string $path) use ($paths) {
            $real = realpath($path) ?: $path;
            foreach ($paths as $other) {
                $otherReal = realpath($other) ?: $other;
                if ($otherReal !== $real && str_starts_with($real, $otherReal.DIRECTORY_SEPARATOR)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * ディレクトリの名前を変える。Windowsでは、中のファイルをほかのプロセスが開いている間は名前を変えられない。
     * 作ったばかりのPHPのファイルを、エディタの拡張機能（PHPの索引を作るもの）やウイルス対策が読みにいくので、
     * 少し待ってやり直す。やり直しても失敗したら、例外を投げる。Linuxのサーバーでは、開かれていても名前を変えられる
     */
    private function move(string $from, string $to): void
    {
        for ($try = 1; $try <= self::MOVE_TRIES; $try++) {
            if (@rename($from, $to)) {
                return;
            }
            usleep(self::MOVE_WAIT_MICROSECONDS);
        }

        throw new \RuntimeException("{$from} を {$to} へ移せませんでした。");
    }

    // ---- しるし ----

    /**
     * ファイルの一覧（パス・大きさ・日時）のしるし。$pathsはファイルかディレクトリ。$suffixesを書いたときは、
     * その終わりのファイルだけを見る
     *
     * @param  list<string>  $paths
     * @param  list<string>  $suffixes
     */
    private function signature(array $paths, array $suffixes): string
    {
        $lines = [];
        foreach ($paths as $path) {
            $files = is_dir($path) ? Finder::create()->in($path)->exclude('vendor')->files() : [new \SplFileInfo($path)];
            foreach ($files as $file) {
                $name = $file->getPathname();
                if ($suffixes !== [] && ! array_filter($suffixes, fn (string $suffix) => str_ends_with($name, '.'.$suffix))) {
                    continue;
                }
                $lines[] = $name."\t".$file->getSize()."\t".$file->getMTime();
            }
        }
        sort($lines);

        return hash('sha256', implode("\n", $lines));
    }

    /** 前に作り直したときのしるし。記録が無ければnull */
    private function savedState(): ?array
    {
        $path = $this->basePath.'/'.self::STATE_FILE;
        if (! is_file($path)) {
            return null;
        }
        $state = json_decode((string) file_get_contents($path), true);

        return is_array($state) ? $state : null;
    }

    /** しるしを記録する。一時ファイルに書いてから名前を変え、途中で止まっても壊れた記録を残さない */
    private function saveState(array $state): void
    {
        File::replace($this->basePath.'/'.self::STATE_FILE, json_encode($state + ['at' => now()->toIso8601String()]));
    }
}
