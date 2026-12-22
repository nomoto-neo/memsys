<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * 公開ディレクトリのファイルのURLに、更新日時（?ts=）を付けるヘルパー（asset_ts）。
 */
class AssetTsTest extends TestCase
{
    /** テストのために公開ディレクトリに置くファイル。ほかのファイルとぶつからない名前にする */
    private const FILE = 'asset_ts_test/site.css';

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('asset_ts_test'));

        parent::tearDown();
    }

    public function test_existing_file_gets_its_modified_time(): void
    {
        File::ensureDirectoryExists(public_path('asset_ts_test'));
        File::put(public_path(self::FILE), 'body { color: #000; }');
        touch(public_path(self::FILE), 1766480000);
        clearstatcache();

        $this->assertSame(asset(self::FILE).'?ts=1766480000', asset_ts(self::FILE));
    }

    public function test_replacing_the_file_changes_the_url(): void
    {
        File::ensureDirectoryExists(public_path('asset_ts_test'));
        File::put(public_path(self::FILE), 'body { color: #000; }');
        touch(public_path(self::FILE), 1766480000);
        clearstatcache();
        $before = asset_ts(self::FILE);

        // 差し替えると更新日時が変わる
        touch(public_path(self::FILE), 1766480060);
        clearstatcache();

        $this->assertNotSame($before, asset_ts(self::FILE));
        $this->assertSame(asset(self::FILE).'?ts=1766480060', asset_ts(self::FILE));
    }

    public function test_missing_file_returns_plain_asset_url(): void
    {
        $this->assertSame(asset('asset_ts_test/none.css'), asset_ts('asset_ts_test/none.css'));
    }
}
