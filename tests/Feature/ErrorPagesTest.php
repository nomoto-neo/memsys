<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * フレームワークのエラーの画面（packages/neobit/core/resources/error_views/errors/）。
 * Laravelの英語の画面の代わりに、日本語の見出しを出す。アプリのresources/views/errors/に置けば、そちらが先。
 */
class ErrorPagesTest extends TestCase
{
    /** 試すためにアプリの側へ置く、404の画面 */
    private const APP_404 = 'views/errors/404.blade.php';

    public function test_missing_page_shows_the_japanese_404(): void
    {
        $this->get('/no-such-page-for-error-test')
            ->assertNotFound()
            ->assertSee('ページが見つかりません')
            ->assertDontSee('Not Found');
    }

    public function test_each_status_shows_its_heading(): void
    {
        $headings = [
            401 => 'ログインが必要です',
            403 => 'このページは表示できません',
            419 => '有効期限が切れました',
            429 => '時間を置いて再度お試しください',
            500 => 'エラーが発生しました',
        ];

        foreach ($headings as $status => $heading) {
            Route::get("/__error_test/{$status}", fn () => abort($status));

            $this->get("/__error_test/{$status}")
                ->assertStatus($status)
                ->assertSee($heading)
                ->assertSee('<div class="code">'.$status.'</div>', false);
        }

        // 419だけは、することを小さい文で添える
        $this->get('/__error_test/419')->assertSee('前の画面に戻り、再読み込みしてから再度お試しください。');
    }

    public function test_503_shows_the_maintenance_page(): void
    {
        Route::get('/__error_test/503', fn () => abort(503));

        $this->get('/__error_test/503')
            ->assertStatus(503)
            ->assertSee('ただいまメンテナンス中です')
            ->assertSee('しばらくお待ちください。');
    }

    public function test_status_without_its_own_page_uses_the_4xx_or_5xx_page(): void
    {
        // 405・413には番号の画面が無いので、4xx・5xxの画面が、起きたエラーの番号を出す
        $fallbacks = [
            405 => 'このページは表示できません',
            413 => 'このページは表示できません',
            502 => 'エラーが発生しました',
        ];

        foreach ($fallbacks as $status => $heading) {
            Route::get("/__error_test/{$status}", fn () => abort($status));

            $this->get("/__error_test/{$status}")
                ->assertStatus($status)
                ->assertSee($heading)
                ->assertSee('<div class="code">'.$status.'</div>', false);
        }
    }

    public function test_page_of_the_app_comes_first(): void
    {
        // 見本のサイトはresources/views/errors/を持たないので、試す間だけ置いて、終わったら消す
        $path = resource_path(self::APP_404);
        File::ensureDirectoryExists(dirname($path));

        try {
            File::put($path, 'アプリの404');
            $this->get('/no-such-page-for-error-test')->assertNotFound()->assertSee('アプリの404');
        } finally {
            File::delete($path);
            if (File::isEmptyDirectory(dirname($path))) {
                File::deleteDirectory(dirname($path));
            }
        }
    }

    public function test_vite_manifest_is_not_served(): void
    {
        // public/.htaccessが入口に回したときと同じく、ほかの無いURLと同じ404になる
        $this->get('/build/manifest.json')->assertNotFound()->assertSee('ページが見つかりません');
    }

    public function test_error_views_are_added_once_without_dots(): void
    {
        $added = array_filter(config('view.paths'), fn (string $path) => str_ends_with($path, 'error_views'));

        $this->assertCount(1, $added);
        $this->assertStringNotContainsString('..', reset($added));
    }

    public function test_site_name_is_shown_only_when_set(): void
    {
        config(['neobit.site.name' => 'テストサイト']);
        $this->get('/no-such-page-for-error-test')
            ->assertSee('<title>ページが見つかりません - テストサイト</title>', false)
            ->assertSee('&copy; テストサイト', false);

        config(['neobit.site.name' => '']);
        $this->get('/no-such-page-for-error-test')
            ->assertSee('<title>ページが見つかりません</title>', false)
            ->assertDontSee('&copy;', false);
    }
}
