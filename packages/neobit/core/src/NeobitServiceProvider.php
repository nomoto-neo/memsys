<?php

namespace Neobit\Core;

use Illuminate\Support\ServiceProvider;
use Neobit\Core\Console\AccessDeniedOff;
use Neobit\Core\Console\BasicAuthRules;
use Neobit\Core\Console\CheckGatekeeper;
use Neobit\Core\Console\CleanupTemporaryData;
use Neobit\Core\Console\Publish;
use Neobit\Core\Console\ReportOperationLogs;
use Neobit\Core\Console\ResetTwoFactor;
use Neobit\Core\Console\SetNextId;
use Neobit\Core\Console\FileWatch;
use Neobit\Core\Console\Rebuild;

/**
 * ネオビットフレームワークの共通部品を、アプリに組み込む。
 * Composer の自動検出で読み込まれる。
 */
class NeobitServiceProvider extends ServiceProvider
{
    /** 既定値を持つ設定の節の名前。config/neobit/ の同じ名前のファイルが既定値になる */
    private const CONFIG_SECTIONS = [
        'site',
        'route',
        'layouts',
        'form',
        'auth',
        'code_table',
        'operation_log',
        'security',
        'file_watch',
        'seo',
        'schedule',
        'upload',
        'cleanup',
    ];

    /**
     * 設定の既定値を、節ごとに登録する。アプリの config/neobit.php の節に書いたキーが、これに優先する。
     * アプリは変える値だけを書くので、パッケージの更新で足した既定の値が、アプリのファイルを直さずに効く。
     * 混ぜるのは節の中の1段目のキーだけで、その中の配列は、アプリが書くと丸ごと置き換わる。
     * wordpressは既定値を持たない。アプリの節に項目が1つでもあることが、WordPressを置く印になるため。
     * あわせて、フレームワークのエラーの画面を、Laravelの英語の画面より先に探す場所に足す。
     */
    public function register(): void
    {
        foreach (self::CONFIG_SECTIONS as $section) {
            $this->mergeConfigFrom(__DIR__."/../config/neobit/{$section}.php", "neobit.{$section}");
        }

        // エラーの画面（errors::404など）は、view.pathsの各場所のerrors/を順に探し、最後にLaravelの画面を探す。
        // 最後に足すと、アプリのresources/views/errors/が先、フレームワークが次、Laravelが最後になる。
        // 中がerrors/だけの場所にするのは、名前空間なしで探す画面の名前とぶつからないため。
        // 設定をキャッシュしていると、もう入っているので足さない。パスに..を入れない（boot()の画面と同じ理由）
        $errorViews = dirname(__DIR__).'/resources/error_views';
        $viewPaths = (array) config('view.paths', []);
        if (! in_array($errorViews, $viewPaths, true)) {
            config(['view.paths' => [...$viewPaths, $errorViews]]);
        }
    }

    /** 画面（neobit::）・マイグレーション・ルートと、設定を写す手段・共通部品のArtisanコマンドを登録する */
    public function boot(): void
    {
        // アプリは、resources/views/vendor/neobit/ に同じ名前で置いて、画面を上書きする。
        // パスに..を入れない。view:cacheは実際のパスでコンパイルするので、..があると別のファイルとみなされ、画面を開くときに作り直そうとする
        $this->loadViewsFrom(dirname(__DIR__).'/resources/views', 'neobit');

        // 共通のテーブルのマイグレーション（php artisan migrate で、アプリのものと一緒に流れる）
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // アップロードファイルのルート（uploads.tmp・uploads.show）
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        if ($this->app->runningInConsole()) {
            // 設定の見本とメールのテンプレートは、vendor:publishではなくneobit:publish（Neobit\Core\Console\Publish）で写す。
            // 更新のときに、手を入れたファイルを残して新しいものを.pkgnewに置くため
            $this->commands([
                Publish::class,
                AccessDeniedOff::class,
                BasicAuthRules::class,
                CheckGatekeeper::class,
                CleanupTemporaryData::class,
                ReportOperationLogs::class,
                ResetTwoFactor::class,
                SetNextId::class,
                FileWatch::class,
                Rebuild::class,
            ]);
        }
    }
}
