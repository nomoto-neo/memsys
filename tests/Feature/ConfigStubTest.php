<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * フレームワークの設定の見本（packages/neobit/core/stubs/config/neobit.php）。
 * php artisan neobit:publish で、アプリの config/ へ写すもの。節の行は生かし、全部の項目を既定の値のままコメントにして並べる。
 */
class ConfigStubTest extends TestCase
{
    public function test_stub_as_it_is_overrides_nothing(): void
    {
        // 写したままの見本は、どの節も空。値を持っていると、その値が既定値の代わりに固定される
        foreach (eval('?>'.$this->stub()) as $section => $values) {
            $this->assertSame([], $values, "{$section}の節が値を持っています");
        }
    }

    public function test_stub_shows_every_section(): void
    {
        // パッケージの既定の値のファイルと、WordPressの節を、全部見せていること
        $sections = array_map(fn (string $path) => basename($path, '.php'), glob(base_path('packages/neobit/core/config/neobit/*.php')));

        // 見本は機能の順に並べてあるので、名前の順にそろえて比べる
        $shown = array_keys(eval('?>'.$this->stub()));
        sort($shown);
        $expected = [...$sections, 'wordpress'];
        sort($expected);

        $this->assertSame($expected, $shown);
    }

    public function test_stub_comments_match_the_package_defaults(): void
    {
        // 節ごとに、見本の値の行のコメントを外した値が、パッケージの既定の値と同じこと。項目の漏れ・余り・順番の違いも見る。
        // 既定の値を変えたのに見本を直し忘れると、ここで落ちる
        foreach (glob(base_path('packages/neobit/core/config/neobit/*.php')) as $path) {
            $section = basename($path, '.php');
            $matched = preg_match("/^    '{$section}' => \\[\\n(.*?)^    \\],\\n/ms", $this->stub(), $match);
            $this->assertSame(1, $matched, "{$section}の節が見本にありません");

            // 値の行はコメントを外し、項目の説明の行は捨てる。値の行は、「// 」の後ろがキー（'）か配列の閉じ（]）で始まるか、
            // 字下げされた配列の中の行。説明の行は、項目と同じ高さで、そのどちらでもない文で始まる
            $lines = [];
            foreach (explode("\n", rtrim($match[1], "\n")) as $line) {
                if (preg_match('/^        \/\/ (.*)$/', $line, $m) && preg_match('/^(\s|\'|\])/', $m[1])) {
                    $lines[] = '        '.$m[1];
                }
            }
            $evaluated = eval("return [\n".implode("\n", $lines)."\n];");
            $this->assertSame(require $path, $evaluated, "{$section}の節の見本が、既定の値と違います");
        }
    }

    /** 見本のファイルの中身 */
    private function stub(): string
    {
        return file_get_contents(base_path('packages/neobit/core/stubs/config/neobit.php'));
    }
}
