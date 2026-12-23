<?php

namespace Tests\Feature;

use Neobit\Core\Operations\PackagePublisher;
use Tests\TestCase;

/**
 * 公開ディレクトリのフレームワークのJS・CSS（public/vendor/pkg）が、フレームワークのものからコメントを落としたものと同じであること。
 * フレームワークのJS・CSSを直したのに、php artisan neobit:publishを流し忘れたときに気付くため。
 * 写しにコメントやフレームワークの名前が残っていないことも確かめる。ブラウザから見えるため。
 */
class PublishedAssetsTest extends TestCase
{
    public function test_public_copies_match_the_framework_files(): void
    {
        foreach (['js', 'css'] as $type) {
            $sourceDir = base_path('vendor/neobit/core/resources/'.$type);
            $targetDir = public_path(PackagePublisher::ASSET_DIR.'/'.$type);
            $sources = $this->filesIn($sourceDir);

            // 同じ名前のファイルが、同じ並びである。無くなったファイルの写しも残っていない
            $this->assertSame($sources, $this->filesIn($targetDir), "public/vendor/pkg/{$type} の写しが古いです。php artisan neobit:publish を流してください。");

            // 中身が、コメントを落としたものと同じ。改行はそろえて比べる
            foreach ($sources as $name) {
                $this->assertSame(
                    PackagePublisher::publicAssetContents($type, (string) file_get_contents($sourceDir.'/'.$name)),
                    $this->normalized($targetDir.'/'.$name),
                    "public/vendor/pkg/{$type}/{$name} の写しが古いです。php artisan neobit:publish を流してください。",
                );
            }
        }
    }

    public function test_public_copies_show_no_comments_or_framework_name(): void
    {
        foreach (['js', 'css'] as $type) {
            $targetDir = public_path(PackagePublisher::ASSET_DIR.'/'.$type);
            foreach ($this->filesIn($targetDir) as $name) {
                $contents = $this->normalized($targetDir.'/'.$name);
                $file = "public/vendor/pkg/{$type}/{$name}";

                $this->assertStringNotContainsStringIgnoringCase('neobit', $contents, "{$file} に neobit の名前が残っています。");

                // コードの後ろに書いたコメントは落とせないので、元のファイルで行を分けて書く
                foreach (explode("\n", $contents) as $number => $line) {
                    $this->assertDoesNotMatchRegularExpression(
                        '#\s//\s|/\*.*\*/|^\s*\*(\s|/|$)#',
                        $line,
                        "{$file} の ".($number + 1).' 行目にコメントが残っています。元のファイルで、コメントを行を分けて書いてください。',
                    );
                }
            }
        }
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

    /** ファイルの中身。改行を\nにそろえる */
    private function normalized(string $file): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents($file));
    }
}
