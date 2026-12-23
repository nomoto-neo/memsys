<?php

namespace Neobit\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Neobit\Core\Operations\PackagePublisher;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * 設定の見本・メールのテンプレート・JSとCSSを、案件へ写すコマンド。php artisan neobit:publishで動く。判断は
 * Neobit\Core\Operations\PackagePublisherにある。
 *
 * 最初の写しも、フレームワークを更新したときの取り込みも、これ1つで行う。案件のcomposer.jsonのpost-update-cmdに入れ、
 * composer updateのたびに動かす。composer installでは動かないので、サーバーのデプロイでは何も書き換えない。
 * 設定の見本とメールのテンプレートは、手を入れたファイルには新しいものを.pkgnewに置くので、--diffで見比べて要るところを写し、.pkgnewを消す。
 * JSとCSSは、公開ディレクトリのvendor/pkgへ毎回上書きで写す。ブラウザから見えるので、コメントは落として写す。
 */
#[Signature('neobit:publish
    {--status : 見比べ待ちの.pkgnewの一覧を出す。何も書き換えない}
    {--diff : 案件のファイルと.pkgnewの違いを出す。何も書き換えない}')]
#[Description('設定の見本・メールのテンプレート・JSとCSSを案件へ写す。手を入れた設定とテンプレートには、新しいものを.pkgnewに置く')]
class Publish extends Command
{
    use StatusLines;

    /** 結果の種類ごとに、表示の左に出す言葉 */
    private const RESULT_LABELS = [
        PackagePublisher::COPIED => '写した',
        PackagePublisher::REPLACED => '置き換えた',
        PackagePublisher::PKGNEW => '.pkgnew を置いた',
        PackagePublisher::PKGNEW_REMOVED => '要らなくなった .pkgnew を消した',
        PackagePublisher::GONE => 'パッケージから無くなった',
        PackagePublisher::REMOVED => 'パッケージから無くなったので消した',
    ];

    public function handle(): int
    {
        // コンテナから作る。テストで、作業用のディレクトリを見る写し手に差し替えられるようにするため
        $publisher = $this->laravel->make(PackagePublisher::class, [
            'basePath' => base_path(),
            'packagePath' => dirname(__DIR__, 2),
            'publicPath' => public_path(),
        ]);

        // 見比べ待ちの一覧
        if ($this->option('status')) {
            $pending = $publisher->pending();
            if ($pending === []) {
                $this->infoLine('見比べ待ちの .pkgnew はありません。');

                return self::SUCCESS;
            }
            foreach ($pending as $path => $time) {
                $this->components->twoColumnDetail($path, date('Y-m-d H:i', $time));
            }

            return self::SUCCESS;
        }

        // 違い。足した行を緑、消した行を赤にする。テンプレートのタグを色の指定と読み違えないよう、行はエスケープして出す
        if ($this->option('diff')) {
            $pending = $publisher->pending();
            if ($pending === []) {
                $this->infoLine('見比べ待ちの .pkgnew はありません。');

                return self::SUCCESS;
            }
            foreach (array_keys($pending) as $path) {
                $diff = $publisher->diff($path);
                if ($diff === '') {
                    $this->line(OutputFormatter::escape("{$path} は、案件のファイルと同じです。消してかまいません。"));

                    continue;
                }
                foreach (explode("\n", rtrim($diff, "\n")) as $line) {
                    $escaped = OutputFormatter::escape($line);
                    $this->line(match (true) {
                        str_starts_with($line, '+++'), str_starts_with($line, '---') => "<options=bold>{$escaped}</>",
                        str_starts_with($line, '@@') => "<fg=cyan>{$escaped}</>",
                        str_starts_with($line, '+') => "<fg=green>{$escaped}</>",
                        str_starts_with($line, '-') => "<fg=red>{$escaped}</>",
                        default => $escaped,
                    });
                }
                $this->newLine();
            }

            return self::SUCCESS;
        }

        // 写す。変わったものが無ければ、そう言って終わる
        $results = $publisher->publish();
        if ($results === []) {
            $this->infoLine('パッケージのファイルは、前に写したときから変わっていません。');

            return self::SUCCESS;
        }

        $this->infoLine('パッケージのファイルを写しました。');
        foreach ($results as $path => $result) {
            $this->components->twoColumnDetail(self::RESULT_LABELS[$result], $path);
        }
        $this->newLine();

        // 手を入れたファイルがあれば、見比べ方を案内する
        if (in_array(PackagePublisher::PKGNEW, $results, true)) {
            $this->warnLine('手を入れたファイルの新しい版を、.pkgnew に置きました。php artisan neobit:publish --diff で見比べ、要るところを写してから、.pkgnew を消してください。');
        }

        return self::SUCCESS;
    }
}
