<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * パッケージ（packages/neobit/core）の中のコメントと文書が、案件に無いファイルを案内していないこと。
 * パッケージは案件のvendor/の下に入るので、見本のサイトだけにある場所を書くと、案件では開けない。
 */
class PackageReferencesTest extends TestCase
{
    /**
     * パッケージのファイルのうち、パターンに当たる行を「ファイル:行番号 当たった文字」で返す。
     *
     * @return list<string>
     */
    private function linesMatching(string $pattern): array
    {
        $found = [];
        foreach (File::allFiles(base_path('packages/neobit/core'), hidden: true) as $file) {
            foreach (explode("\n", $file->getContents()) as $index => $line) {
                if (preg_match($pattern, $line, $matches) === 1) {
                    $found[] = $file->getRelativePathname().':'.($index + 1).' '.$matches[0];
                }
            }
        }

        return $found;
    }

    public function test_package_does_not_point_to_the_place_in_the_sample_site(): void
    {
        $this->assertSame([], $this->linesMatching('#packages/neobit/core#'));
    }

    public function test_package_does_not_point_to_the_memos_of_the_sample_site(): void
    {
        $this->assertSame([], $this->linesMatching('#docs/[a-z0-9-]+-spec\.md#'));
    }

    public function test_files_named_in_the_guide_exist(): void
    {
        // 利用ガイドが案内するパッケージの中のファイルと、ガイドのページどうしのリンクの先があること
        $package = base_path('packages/neobit/core');
        $missing = [];
        foreach ([$package.'/guide.md', ...File::glob($package.'/docs/*.md')] as $page) {
            // 書き方の見本として`で囲んだリンクは、案内ではないので除く
            $text = preg_replace('/`\[[^`]*`/', '', File::get($page));

            preg_match_all('#`vendor/neobit/core/([A-Za-z0-9_./-]+)`#', $text, $paths);
            foreach ($paths[1] as $path) {
                if (! File::exists($package.'/'.$path)) {
                    $missing[] = basename($page).' '.$path;
                }
            }

            preg_match_all('#\]\(([a-z0-9_./-]+\.md)\)#', $text, $links);
            foreach ($links[1] as $link) {
                if (! File::exists(dirname($page).'/'.$link)) {
                    $missing[] = basename($page).' '.$link;
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
