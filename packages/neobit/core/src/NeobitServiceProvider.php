<?php

namespace Neobit\Core;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;
use Neobit\Core\Auth\LegacyPasswordUserProvider;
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
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Models\Passkey;
use Neobit\Core\Models\Redirect;
use Neobit\Core\Operations\OperationRecorder;
use Neobit\Core\Security\AdminRequestLimit;

/**
 * ネオビットフレームワークの共通部品を、アプリに組み込む。
 * Composer の自動検出で読み込まれる。
 * どの案件でも同じになる設定はここで行い、案件のAppServiceProviderには書かせない。
 * 案件のAppServiceProviderより先に動くので、案件が同じ名前で書いたものが、ここの設定に優先する。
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
     * あわせて、フレームワークのエラーの画面を、Laravelの英語の画面より先に探す場所に足し、パスキーのパッケージを設定する。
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

        // パスキーのパッケージ（laravel/passkeys）のルートを止める。1つのガードだけを前提にしているので使わず、
        // 使う案件が、トレイトのPasskeyLogin・PasskeyManagementのルートを自分で書く。
        // パッケージのルートはパッケージのboot()で登録されるので、それより前のここで止める
        Passkeys::ignoreRoutes();

        // パッケージが使うモデルを、ログインする人の種類に共通のpasskeysテーブルのモデルに差し替える
        Passkeys::usePasskeyModel(Passkey::class);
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

        $this->loadJapaneseMessages();
        $this->configureLogin();

        // 管理画面の「リダイレクト」の短い名前。操作ログの対象の種類に使う。業務のモデルは、案件がenforceMorphMap()で足す
        Relation::morphMap(['redirect' => Redirect::class]);

        // 信頼するプロキシ（.envのTRUSTED_PROXIES）から届いたX-Forwarded-Forを、訪問者のIPアドレスとして使う。
        // ログインの試行制限・回数の制限・操作ログなど、IPアドレスを使うところの全部に効く。このヘッダーは送る側が
        // 自由に書けるので、信頼するプロキシのほかから届いたものは使わない。書いていなければ、直接つないできた相手の
        // IPアドレスを使う
        if (! empty(config('neobit.security.trusted_proxies'))) {
            TrustProxies::at(config('neobit.security.trusted_proxies'));
        }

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

    /**
     * 検証のエラーなどの日本語の文言を、Laravelの英語版と案件の文言の間に入れる。
     * Laravelは後から足した場所の文言を優先するので、フレームワークの場所の後に、案件の場所をもう一度足す。
     * 案件は、変える文言のキーだけを書けばよい。
     */
    private function loadJapaneseMessages(): void
    {
        $this->loadTranslationsFrom(dirname(__DIR__).'/resources/lang');
        $this->loadTranslationsFrom($this->app->langPath());
    }

    /** ログインまわりの、どの案件でも同じになる設定を行う */
    private function configureLogin(): void
    {
        // ログインとログアウトを操作ログに残す。どの種類の人の、パスワード・2段階目・パスキー・
        // 「ログイン状態を保持する」のどの入り方でも、Laravelがこのイベントを出す
        Event::listen(fn (Login $event) => OperationRecorder::record(OperationLogAction::Login, operator: $event->user));
        Event::listen(function (Logout $event) {
            // ログインしていない状態でログアウトが呼ばれたときは、誰のものでもないので書かない
            if ($event->user !== null) {
                OperationRecorder::record(OperationLogAction::Logout, operator: $event->user);
            }
        });

        // 古い方式のパスワードを、ログインのときに今の方式へ置き換える照合。
        // 既存のシステムから会員を移した案件が、config/auth.phpのプロバイダーのdriverに、この名前を書いて使う
        Auth::provider('eloquent-legacy', fn ($app, array $config) => new LegacyPasswordUserProvider($app['hash'], $config['model']));

        // ログイン後の管理画面の全体に掛ける、スタッフごとの回数の制限。
        // 案件のroutes/admin.phpが、ログイン中のスタッフのグループでthrottle:admin-screenとして使う
        RateLimiter::for('admin-screen', AdminRequestLimit::limit(...));
    }
}
