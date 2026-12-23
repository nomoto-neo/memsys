<?php

namespace Tests\Feature;

use Neobit\Core\Operations\PackagePublisher;
use Tests\TestCase;

/**
 * 公開ディレクトリのフレームワークのJS・CSS（public/vendor/pkg）が、フレームワークのものと同じであること。
 * フレームワークのJS・CSSを直したのに、php artisan neobit:publishを流し忘れたときに気付くため。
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

            // 中身が同じ。改行はそろえて比べる
            foreach ($sources as $name) {
                $this->assertSame(
                    $this->normalized($sourceDir.'/'.$name),
                    $this->normalized($targetDir.'/'.$name),
                    "public/vendor/pkg/{$type}/{$name} の写しが古いです。php artisan neobit:publish を流してください。",
                );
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
