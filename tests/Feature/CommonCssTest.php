<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 全部の画面で使うCSS（フレームワークのresources/css/global.css）。訪問者の側と企業会員の
 * _common_headと、管理画面のレイアウトが読み込む。
 * 確認コードの入力欄には、見本の文字「000000」を出す。
 */
class CommonCssTest extends TestCase
{
    /** 共通のCSSを読み込む<link>の形 */
    private const CSS_LINK = '#<link[^>]+/vendor/pkg/css/global\.css\?ts=\d+#';

    public function test_every_kind_of_screen_loads_the_common_css(): void
    {
        // 訪問者の側・企業会員・管理画面の画面
        foreach (['/password/reset', '/company/password/reset', route('admin.login')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression(self::CSS_LINK, $html, $url);
        }
    }

    public function test_code_input_has_a_placeholder(): void
    {
        foreach (['/password/reset', '/company/password/reset'] as $url) {
            $this->get($url)->assertOk()->assertSee('placeholder="000000"', false);
        }
    }

    public function test_common_css_has_the_rules_every_screen_relies_on(): void
    {
        $css = file_get_contents(base_path('packages/neobit/core/resources/css/global.css'));

        // 見本の文字の濃さ
        $this->assertMatchesRegularExpression('/::placeholder\s*\{\s*opacity:\s*0\.5\s*!important;/', $css);

        // エラー欄の表示、読み取り専用の表示、WYSIWYGの本文、削除済みの行
        foreach ([
            '.invalid-feedback:not(:empty)',
            '.form-control[readonly]',
            '.form-select:disabled',
            '.form-check-input:disabled:checked',
            '.wysiwyg-content img',
            '.table > tbody > tr.row-deleted > td',
        ] as $selector) {
            $this->assertStringContainsString($selector.' {', $css, $selector);
        }
    }
}
