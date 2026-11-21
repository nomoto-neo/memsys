<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * フレームワークの設定の見本（packages/neobit/core/stubs/config/neobit.php）。
 * php artisan neobit:publish で、アプリの config/ へ写すもの。全部の項目を、既定の値のままコメントにして並べる。
 */
class ConfigStubTest extends TestCase
{
    public function test_stub_as_it_is_overrides_nothing(): void
    {
        // 写したままの見本は、値を1つも持たない。持っていると、その値が既定値の代わりに固定される
        $this->assertSame([], eval('?>'.$this->stub()));
    }

    public function test_stub_shows_every_section(): void
    {
        // パッケージの既定の値のファイルと、WordPressの節を、全部見せていること
        $sections = array_map(fn (string $path) => basename($path, '.php'), glob(base_path('packages/neobit/core/config/neobit/*.php')));

        foreach ([...$sections, 'wordpress'] as $section) {
            $this->assertStringContainsString("// '{$section}' => ", $this->stub(), "{$section}の節が見本にありません");
        }
    }

    public function test_stub_comments_match_the_package_defaults(): void
    {
        // 節ごとに、見本のコメントを外した値が、パッケージの既定の値と同じこと。項目の漏れ・余り・順番の違いも見る。
        // 既定の値を変えたのに見本を直し忘れると、ここで落ちる
        foreach (glob(base_path('packages/neobit/core/config/neobit/*.php')) as $path) {
            $section = basename($path, '.php');
            $matched = preg_match("/^    \\/\\/ '{$section}' => \\[\\n.*?^    \\/\\/ \\],\\n/ms", $this->stub(), $match);
            $this->assertSame(1, $matched, "{$section}の節が見本にありません");

            // 各行の頭の「// 」を1つ外すと、そのまま動く節になる
            $uncommented = preg_replace('/^    \/\/ ?/m', '    ', $match[0]);
            $evaluated = eval("return [\n{$uncommented}];");
            $this->assertSame(require $path, $evaluated[$section], "{$section}の節の見本が、既定の値と違います");
        }
    }

    /** 見本のファイルの中身 */
    private function stub(): string
    {
        return file_get_contents(base_path('packages/neobit/core/stubs/config/neobit.php'));
    }
}
