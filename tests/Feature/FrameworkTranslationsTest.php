<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Neobit\Core\NeobitServiceProvider;
use Tests\TestCase;

/**
 * フレームワークが持つ日本語の文言（packages/neobit/core/resources/lang）。
 * 案件の文言 → フレームワーク → Laravelの順に優先されることを確かめる。
 */
class FrameworkTranslationsTest extends TestCase
{
    public function test_common_messages_come_from_the_framework(): void
    {
        $this->assertArrayNotHasKey('required', require lang_path('ja/validation.php'));

        $this->assertSame('この項目は必須です。', __('validation.required', locale: 'ja'));
        $this->assertSame('時間を置いて再度お試しください', __('Too Many Requests', locale: 'ja'));
    }

    public function test_messages_of_the_project_win_over_the_framework(): void
    {
        // 案件が一部のキーだけを書いた形を、テスト用の言語ファイルの場所に作る
        $langPath = storage_path('lang');
        File::ensureDirectoryExists($langPath.'/ja');
        File::put($langPath.'/ja/validation.php', "<?php return ['required' => '案件の文言', 'min' => ['string' => '案件の短すぎる']];");
        File::put($langPath.'/ja.json', '{"Too Many Requests": "案件の回数の文言"}');

        // 言語ファイルの場所は、翻訳の部品を作るときに読まれるので、作り直してから起動をやり直す
        $this->app->useLangPath($langPath);
        $this->app->forgetInstance('translation.loader');
        $this->app->forgetInstance('translator');
        (new NeobitServiceProvider($this->app))->boot();
        $translator = $this->app->make('translator');

        $this->assertSame('案件の文言', $translator->get('validation.required', locale: 'ja'));
        $this->assertSame('案件の短すぎる', $translator->get('validation.min.string', locale: 'ja'));
        $this->assertSame('案件の回数の文言', $translator->get('Too Many Requests', locale: 'ja'));

        // 書いていないキーは、同じ組の中でもフレームワークの文言になること
        $this->assertStringStartsWith('この項目', $translator->get('validation.min.numeric', locale: 'ja'));
        $this->assertStringStartsWith('この項目', $translator->get('validation.unique', locale: 'ja'));
    }
}
