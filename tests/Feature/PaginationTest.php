<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 一覧のページ送りと件数の部品（neobit::_pagination・neobit::_pagination_count）。
 */
class PaginationTest extends TestCase
{
    /** 全部で$total件、1ページ20件の一覧の、$page番目のページ */
    private function paginator(int $total, int $page): LengthAwarePaginator
    {
        $items = array_slice(range(1, max($total, 1)), ($page - 1) * 20, $total === 0 ? 0 : 20);

        return new LengthAwarePaginator($items, $total, 20, $page, ['path' => '/list']);
    }

    /** 件数の部品だけを出した文字 */
    private function countText(LengthAwarePaginator $paginator): string
    {
        return trim(Blade::render("@include('neobit::_pagination_count', ['paginator' => \$records])", ['records' => $paginator]));
    }

    public function test_count_is_shown_in_japanese(): void
    {
        $this->assertSame('4053件中 1〜20件', $this->countText($this->paginator(4053, 1)));
        $this->assertSame('4053件中 4041〜4053件', $this->countText($this->paginator(4053, 203)));

        // 件数だけの部品は、1ページに収まる一覧や、1件も無い一覧でも出す
        $this->assertSame('12件中 1〜12件', $this->countText($this->paginator(12, 1)));
        $this->assertSame('0件', $this->countText($this->paginator(0, 1)));
    }

    public function test_links_have_the_count_and_japanese_labels(): void
    {
        $html = (string) $this->paginator(4053, 2)->links('neobit::_pagination');

        $this->assertStringContainsString('4053件中 21〜40件', $html);
        $this->assertStringContainsString('<span class="page-link">2</span>', $html);
        $this->assertStringContainsString('href="/list?page=203"', $html);

        // 「前へ」「次へ」は、スマホの文字と、広い画面の矢印の読み上げの2か所に出る
        foreach (['1' => 'prev', '3' => 'next'] as $page => $rel) {
            $this->assertSame(2, substr_count($html, 'href="/list?page='.$page.'" rel="'.$rel.'"'));
        }
        $this->assertStringContainsString('rel="prev">前へ</a>', $html);
        $this->assertStringContainsString('rel="next">次へ</a>', $html);

        foreach (['Showing', 'results', 'Previous', 'Next'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_links_at_both_ends_are_disabled(): void
    {
        $first = (string) $this->paginator(60, 1)->links('neobit::_pagination');
        $this->assertStringNotContainsString('rel="prev"', $first);
        $this->assertStringContainsString('rel="next"', $first);

        $last = (string) $this->paginator(60, 3)->links('neobit::_pagination');
        $this->assertStringContainsString('rel="prev"', $last);
        $this->assertStringNotContainsString('rel="next"', $last);
    }

    public function test_nothing_is_shown_when_the_list_fits_in_one_page(): void
    {
        $this->assertSame('', trim((string) $this->paginator(20, 1)->links('neobit::_pagination')));
    }

    /** 画面を足したときに、英語のページ送りへ戻らないようにする */
    public function test_every_list_uses_the_japanese_pagination(): void
    {
        $lists = 0;

        foreach ([resource_path('views'), base_path('packages/neobit/core/resources/views')] as $directory) {
            foreach (File::allFiles($directory) as $file) {
                $source = $file->getContents();

                // 部品の説明のコメントにある呼び方は数えない
                if (! str_contains($source, '->links(') || $file->getFilename() === '_pagination.blade.php') {
                    continue;
                }

                $lists++;
                $this->assertSame(
                    substr_count($source, '->links('),
                    substr_count($source, "->links('neobit::_pagination')"),
                    $file->getRelativePathname().'のページ送りが、neobit::_paginationになっていません。',
                );
            }
        }

        $this->assertGreaterThan(0, $lists);
    }
}
