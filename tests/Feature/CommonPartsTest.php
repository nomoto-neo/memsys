<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 訪問者・会員・企業会員の画面の組み立て方。どの画面も<!DOCTYPE html>から</html>までを1つのファイルに書き、
 * 共通の部分は_common_の部品を@includeする。
 * 部品を入れ忘れると、「検索に出さない」の指定やSEOのタグ、処理結果のメッセージが抜ける。画面を開いても
 * 気付きにくいので、ここで見つける。画面はresources/views/から集めるので、後から足した画面も対象になる。
 */
class CommonPartsTest extends TestCase
{
    /** 組み立て方の違う場所。管理画面・レイアウト・メール・PDF・エラーの画面・フレームワークの画面の上書き */
    private const OTHER_DIRS = ['admin', 'layouts', 'mail', 'pdf', 'errors', 'vendor'];

    public function test_every_screen_includes_the_common_parts_once(): void
    {
        foreach ($this->screens() as $name => $source) {
            // 企業会員の画面は、メッセージのほかはcompany/の部品を使う
            $dir = str_starts_with($name, 'company/') ? 'company.' : '';
            $parts = [
                $dir.'_common_head',
                $dir.'_common_header',
                '_common_messages',
                $dir.'_common_footer',
            ];

            preg_match_all("/@include\('((?:company\.)?_common_\w+)'/", $source, $matches);

            $this->assertSame($parts, $matches[1], "{$name} の共通の部品が、足りないか、並びが違います。");
        }
    }

    public function test_every_screen_is_a_whole_html_document(): void
    {
        foreach ($this->screens() as $name => $source) {
            foreach (['<!DOCTYPE html>', '<html', '<head>', '</head>', '<body', '</body>', '</html>'] as $tag) {
                $this->assertSame(1, substr_count($source, $tag), "{$name} の {$tag} が1つではありません。");
            }
        }
    }

    /**
     * <head>を先に出すので、本文や部品の中の@pushは、エラーも出ずに消える。
     */
    public function test_screens_and_parts_do_not_use_layouts_or_stacks(): void
    {
        foreach ($this->visitorViews() as $name => $source) {
            $this->assertDoesNotMatchRegularExpression('/@(extends|push|pushOnce|prepend|stack)\b/', $source, "{$name} で使えない書き方をしています。<head>に足すものは、_common_headの後に直接書いてください。");
        }

        // フレームワークの部品は、訪問者の側の画面からも取り込む
        foreach (File::glob(base_path('vendor/neobit/core/resources/views/_*.blade.php')) as $path) {
            $this->assertDoesNotMatchRegularExpression('/@(push|pushOnce|prepend)\b/', $this->withoutComments(File::get($path)), basename($path));
        }
    }

    /**
     * 訪問者の側の画面。名前が_で始まる部品は入れない。
     *
     * @return array<string, string> 画面の名前 => 中身
     */
    private function screens(): array
    {
        $screens = array_filter(
            $this->visitorViews(),
            fn (string $name) => ! str_starts_with(basename($name), '_'),
            ARRAY_FILTER_USE_KEY,
        );
        $this->assertNotEmpty($screens);

        return $screens;
    }

    /**
     * 訪問者の側の画面と部品。
     *
     * @return array<string, string> 画面の名前 => コメントを除いた中身
     */
    private function visitorViews(): array
    {
        $views = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());
            if (! in_array(strtok($name, '/'), self::OTHER_DIRS, true)) {
                $views[$name] = $this->withoutComments($file->getContents());
            }
        }

        return $views;
    }

    /** Bladeのコメントを除く。説明の中の<head>や@pushを数えないため */
    private function withoutComments(string $source): string
    {
        return preg_replace('/\{\{--.*?--\}\}/s', '', $source);
    }
}
