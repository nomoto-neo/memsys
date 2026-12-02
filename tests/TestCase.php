<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    /** テストのあいだのstorage。入口の見張りの状態など、手元のstorageのファイルを書き換えないため */
    private string $testStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'memsys-test-storage-'.uniqid();
        File::ensureDirectoryExists($this->testStorage);
        $this->app->useStoragePath($this->testStorage);
    }

    /**
     * 編集の画面を開き、フォームの__form_hashの値を返す。更新を送るテストで、送る値に足して使う。
     * 画面にhiddenが書いてあることの確かめにもなる。ログインが要る画面は、呼ぶ前にactingAs()しておく。
     */
    protected function formHash(string $editUrl): string
    {
        $html = $this->get($editUrl)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="__form_hash" value="([^"]+)"/', $html, '編集のフォームに__form_hashのhiddenがありません。');
        preg_match('/name="__form_hash" value="([^"]+)"/', $html, $matches);

        return $matches[1];
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testStorage);

        parent::tearDown();
    }
}
