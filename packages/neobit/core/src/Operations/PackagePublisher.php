<?php

namespace Neobit\Core\Operations;

use RuntimeException;

/**
 * パッケージのファイル（設定の見本・メールのテンプレート・JSとCSS）を、案件へ写す。php artisan neobit:publishから呼ぶ。
 * フレームワークを更新したときに、パッケージの変更を案件へ取り込みやすくするため。
 *
 * ■ 判断（RPMの%config(noreplace)と同じ考え方）
 * 写したときのパッケージのファイルのハッシュを、案件の直下のRECORD_FILEに記録し、次の回にそれと比べる。
 * - パッケージのファイルが記録から変わっていなければ、何もしない
 * - 変わっていて、案件のファイルが写したときのまま（記録と同じ）なら、新しいものに置き換える
 * - 変わっていて、案件のファイルに手を入れてあるなら、案件のファイルは残し、新しいものを「名前.pkgnew」に置く
 * - 案件のファイルが無ければ写す。新しいものと同じなら、記録だけ新しくする
 * - 記録に無い（初めて写す）ときは、案件のファイルが無ければ写し、違えば.pkgnewを置く
 * - パッケージから無くなったファイルは、案件の写しを消さずに知らせる。案件のコードが名前で使っているかもしれないため
 * 案件のファイルがパッケージと同じになったら、残っている.pkgnewは要らないので消す。
 *
 * ■ JSとCSS
 * パッケージのresources/js・resources/cssを、公開ディレクトリのASSET_DIRへ写す。画面はそこからビルドせずに読み込む。
 * 案件は手を入れない前提なので、中身が違えば毎回上書きし、パッケージから無くなったファイルは写しも消す。
 * 記録は付けない。手を入れたいときは、サイトのJSとして別の場所に写して使う。
 * 中身が同じファイルは書き直さない。改ざん監視に、変わっていないファイルを更新として拾わせないため。
 * 写すときはコメントを落とす（publicAssetContents()）。コメントにはフレームワークのクラス名や作りの説明があり、
 * ブラウザから見えるため。元のファイルのコメントは、そのまま残す。
 *
 * ■ ハッシュ
 * 改行を\nにそろえてから取る。Windowsのgitが改行をCRLFにして取り出しても、手を入れたとみなさないため。
 *
 * ■ 違い
 * 案件のファイルと.pkgnewの違いは、PHPで行ごとに求める。サーバーにdiffやgitが無くても見比べられるようにするため。
 * sebastian/diffはPHPUnitの付属で、composer install --no-devでは入らないので使わない。
 */
final class PackagePublisher
{
    // ---- 置き場所 ----

    /** 記録のファイル（案件の直下）。gitで管理し、作業する人の間で共有する */
    public const RECORD_FILE = 'neobit-publish.json';

    /** 記録の頭に置く説明のキーと文 */
    private const RECORD_NOTE_KEY = '_';

    private const RECORD_NOTE = 'php artisan neobit:publish が、写したときのパッケージのファイルのハッシュを記録する。手で書き換えない';

    /** 手を入れた案件のファイルの隣に、新しいものを置くときに足す名前 */
    public const PKGNEW_SUFFIX = '.pkgnew';

    /** 設定の見本。案件の直下からのパス => パッケージの直下からのパス */
    private const CONFIG_TARGET = ['config/neobit.php' => 'stubs/config/neobit.php'];

    /** メールのテンプレートの置き場所。案件とパッケージで同じパス */
    private const MAIL_TEMPLATE_DIR = 'resources/mail-templates';

    /** JSとCSSの写し先（公開ディレクトリの下）。URLにフレームワークの名前を出さないため、pkgにしている */
    public const ASSET_DIR = 'vendor/pkg';

    /** 写すJSとCSSのディレクトリ。パッケージのresourcesの下と、ASSET_DIRの下で同じ名前 */
    private const ASSET_TYPES = ['js', 'css'];

    // ---- 結果の種類 ----

    /** 案件に無かったので写した */
    public const COPIED = 'copied';

    /** 手を入れていなかったので、新しいものに置き換えた */
    public const REPLACED = 'replaced';

    /** 手を入れてあったので、新しいものを.pkgnewに置いた */
    public const PKGNEW = 'pkgnew';

    /** 案件のファイルがパッケージと同じになったので、要らない.pkgnewを消した */
    public const PKGNEW_REMOVED = 'pkgnew_removed';

    /** パッケージから無くなった。案件の写しは消さない */
    public const GONE = 'gone';

    /** パッケージから無くなったJSとCSSの写しを消した */
    public const REMOVED = 'removed';

    // ---- 違い ----

    /** 違いの前後に出す、変わっていない行の数 */
    private const DIFF_CONTEXT = 3;

    /** 公開ディレクトリ */
    private readonly string $publicPath;

    /**
     * @param  string  $basePath  案件の直下
     * @param  string  $packagePath  パッケージの直下
     * @param  string|null  $publicPath  公開ディレクトリ。省くと案件の直下のpublic
     */
    public function __construct(
        private readonly string $basePath,
        private readonly string $packagePath,
        ?string $publicPath = null,
    ) {
        $this->publicPath = $publicPath ?? $basePath.'/public';
    }

    /**
     * 写すものを写し、記録を新しくする。何かしたものだけを返す。
     *
     * @return array<string, string> 案件の直下からのパス => 結果の種類（.pkgnewのときは.pkgnewのパス）
     */
    public function publish(): array
    {
        $record = $this->readRecord();
        $results = [];

        foreach ($this->targets() as $target => $source) {
            $packageFile = $this->packagePath.'/'.$source;
            $targetFile = $this->basePath.'/'.$target;
            $packageHash = $this->hash($packageFile);
            $recordedHash = $record[$target] ?? null;
            $targetHash = is_file($targetFile) ? $this->hash($targetFile) : null;

            // パッケージのファイルが前に写したときから変わっていなければ、何もしない
            if ($recordedHash !== $packageHash) {
                if ($targetHash === null) {
                    // 案件に無いので写す
                    $this->copy($packageFile, $targetFile);
                    $targetHash = $packageHash;
                    $results[$target] = self::COPIED;
                } elseif ($targetHash === $packageHash) {
                    // 案件がすでに新しいものと同じ。記録だけ新しくする
                } elseif ($recordedHash !== null && $targetHash === $recordedHash) {
                    // 写したときのままなので、新しいものに置き換える
                    $this->copy($packageFile, $targetFile);
                    $targetHash = $packageHash;
                    $results[$target] = self::REPLACED;
                } else {
                    // 手を入れてあるので残し、新しいものを隣に置く。前の.pkgnewがあれば上書きする
                    $this->copy($packageFile, $targetFile.self::PKGNEW_SUFFIX);
                    $results[$target.self::PKGNEW_SUFFIX] = self::PKGNEW;
                }
                $record[$target] = $packageHash;
            }

            // 案件のファイルがパッケージと同じになっていれば、残っている.pkgnewは要らないので消す
            if ($targetHash === $packageHash && is_file($targetFile.self::PKGNEW_SUFFIX)) {
                unlink($targetFile.self::PKGNEW_SUFFIX);
                $results[$target.self::PKGNEW_SUFFIX] = self::PKGNEW_REMOVED;
            }
        }

        // パッケージから無くなったものは、記録から外して知らせる。案件の写しは消さない
        foreach (array_keys(array_diff_key($record, $this->targets())) as $target) {
            unset($record[$target]);
            $results[$target] = self::GONE;
        }

        $this->writeRecord($record);

        return $results + $this->publishAssets();
    }

    /**
     * JSとCSSを公開ディレクトリへ写す。中身が違うものだけを上書きし、パッケージから無くなったものは消す。
     *
     * @return array<string, string> 案件の公開ディレクトリのパス（public/からの表示） => 結果の種類
     */
    private function publishAssets(): array
    {
        $results = [];
        foreach (self::ASSET_TYPES as $type) {
            $sourceDir = $this->packagePath.'/resources/'.$type;
            $targetDir = $this->publicPath.'/'.self::ASSET_DIR.'/'.$type;
            $sources = is_dir($sourceDir) ? $this->filesIn($sourceDir) : [];

            // 無いものは写し、中身が違うものは上書きする。比べるのも、コメントを落とした後の中身
            foreach ($sources as $name) {
                $targetFile = $targetDir.'/'.$name;
                $label = 'public/'.self::ASSET_DIR.'/'.$type.'/'.$name;
                $contents = self::publicAssetContents($type, (string) file_get_contents($sourceDir.'/'.$name));
                if (! is_file($targetFile)) {
                    $this->put($targetFile, $contents);
                    $results[$label] = self::COPIED;
                } elseif (str_replace("\r\n", "\n", (string) file_get_contents($targetFile)) !== $contents) {
                    $this->put($targetFile, $contents);
                    $results[$label] = self::REPLACED;
                }
            }

            // パッケージから無くなったものは、写しも消す
            $leftovers = is_dir($targetDir) ? array_diff($this->filesIn($targetDir), $sources) : [];
            foreach ($leftovers as $name) {
                unlink($targetDir.'/'.$name);
                $results['public/'.self::ASSET_DIR.'/'.$type.'/'.$name] = self::REMOVED;
            }
        }

        return $results;
    }

    /**
     * 公開ディレクトリに写すJS・CSSの中身を返す。コメントを落とし、改行は\nにそろえる。
     * JSは構文を読まずに済むよう、行を分けて書いたコメントだけを落とす。コードの後ろにはコメントを書かない決まりにしている。
     * 写しが古くないかを確かめるテストからも呼ぶ。
     */
    public static function publicAssetContents(string $type, string $contents): string
    {
        $contents = str_replace("\r\n", "\n", $contents);

        if ($type === 'css') {
            // CSSのコメントは/* */だけなので、全部落とす。行の後ろに残る空白も落とす
            $lines = array_map('rtrim', explode("\n", (string) preg_replace('#/\*.*?\*/#s', '', $contents)));
        } else {
            // JSは、行の頭からのコメントだけを落とす。/*で始まる行からは、*/で終わる行までを落とす
            $lines = [];
            $inBlock = false;
            foreach (explode("\n", $contents) as $line) {
                $trimmed = trim($line);
                if ($inBlock || str_starts_with($trimmed, '/*')) {
                    $inBlock = ! str_ends_with($trimmed, '*/');

                    continue;
                }
                if (! str_starts_with($trimmed, '//')) {
                    $lines[] = $line;
                }
            }
        }

        // 落としたところに残る空の行は、続くものを1行にまとめる。頭と終わりの空の行も落とす
        $kept = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                if ($kept !== [] && end($kept) !== '') {
                    $kept[] = '';
                }

                continue;
            }
            $kept[] = $line;
        }
        while ($kept !== [] && end($kept) === '') {
            array_pop($kept);
        }

        return $kept === [] ? '' : implode("\n", $kept)."\n";
    }

    /**
     * ディレクトリの直下のファイルの名前。名前の順に並べる。
     *
     * @return list<string>
     */
    private function filesIn(string $dir): array
    {
        $names = array_values(array_filter(scandir($dir) ?: [], fn (string $name) => is_file($dir.'/'.$name)));
        sort($names);

        return $names;
    }

    /**
     * 見比べ待ちの.pkgnewの一覧。
     *
     * @return array<string, int> .pkgnewの案件の直下からのパス => 置いた日時（UNIX時刻）
     */
    public function pending(): array
    {
        $pending = [];
        foreach (array_keys($this->targets() + $this->readRecord()) as $target) {
            $file = $this->basePath.'/'.$target.self::PKGNEW_SUFFIX;
            if (is_file($file)) {
                $pending[$target.self::PKGNEW_SUFFIX] = (int) filemtime($file);
            }
        }
        ksort($pending);

        return $pending;
    }

    /**
     * 案件のファイルと.pkgnewの違いを、unified diffの形で返す。違いが無ければ空の文字列。
     *
     * @param  string  $pkgnew  .pkgnewの案件の直下からのパス（pending()のキー）
     */
    public function diff(string $pkgnew): string
    {
        $target = substr($pkgnew, 0, -strlen(self::PKGNEW_SUFFIX));
        $targetFile = $this->basePath.'/'.$target;
        $old = is_file($targetFile) ? $this->lines($targetFile) : [];
        $new = $this->lines($this->basePath.'/'.$pkgnew);

        $hunks = $this->hunks($this->diffOperations($old, $new));
        if ($hunks === '') {
            return '';
        }

        return "--- {$target}\n+++ {$pkgnew}\n".$hunks;
    }

    /**
     * 写すもの。設定の見本と、パッケージにあるメールのテンプレートの全部。
     *
     * @return array<string, string> 案件の直下からのパス => パッケージの直下からのパス
     */
    private function targets(): array
    {
        $targets = self::CONFIG_TARGET;
        $templates = glob($this->packagePath.'/'.self::MAIL_TEMPLATE_DIR.'/*.blade.php') ?: [];
        sort($templates);
        foreach ($templates as $file) {
            $path = self::MAIL_TEMPLATE_DIR.'/'.basename($file);
            $targets[$path] = $path;
        }

        return $targets;
    }

    /**
     * 記録を読む。無ければ空。壊れていたら止める。空とみなすと、手を入れたかどうかを判断できず、全部に.pkgnewを置くため。
     *
     * @return array<string, string> 案件の直下からのパス => ハッシュ
     */
    private function readRecord(): array
    {
        $file = $this->basePath.'/'.self::RECORD_FILE;
        if (! is_file($file)) {
            return [];
        }

        $record = json_decode((string) file_get_contents($file), true);
        if (! is_array($record)) {
            throw new RuntimeException(self::RECORD_FILE.' を読めません。gitの履歴から戻してください。');
        }
        unset($record[self::RECORD_NOTE_KEY]);

        return $record;
    }

    /**
     * 記録を書く。中身が変わらなければ書かない。改ざん監視に、変わっていないファイルを更新として拾わせないため。
     *
     * @param  array<string, string>  $record
     */
    private function writeRecord(array $record): void
    {
        ksort($record);
        $json = json_encode(
            [self::RECORD_NOTE_KEY => self::RECORD_NOTE] + $record,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        )."\n";

        $file = $this->basePath.'/'.self::RECORD_FILE;
        if (! is_file($file) || file_get_contents($file) !== $json) {
            file_put_contents($file, $json);
        }
    }

    /** ファイルの中身のハッシュ。改行を\nにそろえてから取る */
    private function hash(string $file): string
    {
        return 'sha256:'.hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($file)));
    }

    /** パッケージのファイルを写す。置き場所のディレクトリが無ければ作る */
    private function copy(string $from, string $to): void
    {
        if (! is_dir(dirname($to))) {
            mkdir(dirname($to), 0775, true);
        }
        copy($from, $to);
    }

    /** 中身を書く。置き場所のディレクトリが無ければ作る */
    private function put(string $to, string $contents): void
    {
        if (! is_dir(dirname($to))) {
            mkdir(dirname($to), 0775, true);
        }
        file_put_contents($to, $contents);
    }

    /**
     * ファイルを行に分ける。改行は\nにそろえ、最後の改行の後ろの空の行は数えない。
     *
     * @return list<string>
     */
    private function lines(string $file): array
    {
        $text = str_replace("\r\n", "\n", (string) file_get_contents($file));
        if ($text === '') {
            return [];
        }

        return explode("\n", str_ends_with($text, "\n") ? substr($text, 0, -1) : $text);
    }

    /**
     * 2つの行の並びを、残す（' '）・消す（'-'）・足す（'+'）の操作の並びにする。最も長い共通の部分列で求める。
     * 前後の同じ行を先に外し、表を小さくする。設定の見本やテンプレートの大きさなら、残りを表で解いても軽い。
     *
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<array{0: string, 1: string}>
     */
    private function diffOperations(array $old, array $new): array
    {
        // 前と後ろの同じ行を外す
        $head = 0;
        while ($head < count($old) && $head < count($new) && $old[$head] === $new[$head]) {
            $head++;
        }
        $tail = 0;
        while ($tail < count($old) - $head && $tail < count($new) - $head
            && $old[count($old) - 1 - $tail] === $new[count($new) - 1 - $tail]) {
            $tail++;
        }
        $oldMiddle = array_slice($old, $head, count($old) - $head - $tail);
        $newMiddle = array_slice($new, $head, count($new) - $head - $tail);

        // 残りの部分で、後ろから共通の部分列の長さの表を作る
        $oldCount = count($oldMiddle);
        $newCount = count($newMiddle);
        $lengths = array_fill(0, $oldCount + 1, array_fill(0, $newCount + 1, 0));
        for ($i = $oldCount - 1; $i >= 0; $i--) {
            for ($j = $newCount - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $oldMiddle[$i] === $newMiddle[$j]
                    ? $lengths[$i + 1][$j + 1] + 1
                    : max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
            }
        }

        // 表をたどって操作の並びにする。消すほうを先に出す
        $operations = array_map(fn (string $line) => [' ', $line], array_slice($old, 0, $head));
        $i = 0;
        $j = 0;
        while ($i < $oldCount || $j < $newCount) {
            if ($i < $oldCount && $j < $newCount && $oldMiddle[$i] === $newMiddle[$j]) {
                $operations[] = [' ', $oldMiddle[$i++]];
                $j++;
            } elseif ($i < $oldCount && ($j >= $newCount || $lengths[$i + 1][$j] >= $lengths[$i][$j + 1])) {
                $operations[] = ['-', $oldMiddle[$i++]];
            } else {
                $operations[] = ['+', $newMiddle[$j++]];
            }
        }

        return [...$operations, ...array_map(fn (string $line) => [' ', $line], array_slice($old, count($old) - $tail))];
    }

    /**
     * 操作の並びを、unified diffのまとまり（@@ -行,行数 +行,行数 @@）にする。変わった行の前後DIFF_CONTEXT行を付け、
     * 近いまとまりはつなげる。
     *
     * @param  list<array{0: string, 1: string}>  $operations
     */
    private function hunks(array $operations): string
    {
        // 変わった操作の位置
        $changed = array_keys(array_filter($operations, fn (array $operation) => $operation[0] !== ' '));
        if ($changed === []) {
            return '';
        }

        // 前後の行を付けた範囲を作り、重なるか隣り合う範囲はつなげる
        $ranges = [];
        foreach ($changed as $index) {
            $start = max(0, $index - self::DIFF_CONTEXT);
            $end = min(count($operations) - 1, $index + self::DIFF_CONTEXT);
            if ($ranges !== [] && $start <= $ranges[count($ranges) - 1][1] + 1) {
                $ranges[count($ranges) - 1][1] = $end;
            } else {
                $ranges[] = [$start, $end];
            }
        }

        // 各操作の前までに、古いほうと新しいほうで何行進んだか
        $oldBefore = [];
        $newBefore = [];
        $oldLine = 0;
        $newLine = 0;
        foreach ($operations as $index => [$type]) {
            $oldBefore[$index] = $oldLine;
            $newBefore[$index] = $newLine;
            $oldLine += $type === '+' ? 0 : 1;
            $newLine += $type === '-' ? 0 : 1;
        }

        // まとまりごとに、見出しと行を書く。行数が0のまとまりは、その前の行の番号を書く（unified diffの決まり）
        $output = '';
        foreach ($ranges as [$start, $end]) {
            $slice = array_slice($operations, $start, $end - $start + 1);
            $oldLength = count(array_filter($slice, fn (array $operation) => $operation[0] !== '+'));
            $newLength = count(array_filter($slice, fn (array $operation) => $operation[0] !== '-'));
            $oldStart = $oldBefore[$start] + ($oldLength > 0 ? 1 : 0);
            $newStart = $newBefore[$start] + ($newLength > 0 ? 1 : 0);
            $output .= "@@ -{$oldStart},{$oldLength} +{$newStart},{$newLength} @@\n";
            foreach ($slice as [$type, $line]) {
                $output .= $type.$line."\n";
            }
        }

        return $output;
    }
}
