[利用ガイド](../guide.md) ＞ 案件に組み込む

# 案件に組み込む

まっさらな Laravel に `neobit/core` を入れ、管理画面にログインしてフレームワークの画面を開くまでの手順です。上から順に行います。例のコードは、管理画面だけのサイトの形です。会員のあるサイトで書き足すところは、その都度書いてあります。

## 1. 入れる

`composer.json` に、配る用のリポジトリを足します。`github-neobit-core` は、読み取り専用の鍵を結び付けた `~/.ssh/config` の別名です。手元と全部のサーバーに、同じ名前で書いておきます。

```
# ~/.ssh/config
Host github-neobit-core
    HostName github.com
    User git
    IdentityFile ~/.ssh/neobit_core
    IdentitiesOnly yes
```

```json
"repositories": [
    {
        "type": "vcs",
        "url": "git@github-neobit-core:neobitjp/neobit-core.git",
        "no-api": true
    }
]
```

`url` は、必ず別名で書きます。`git@github.com:…` を直接書くと、Composer が非公開のリポジトリの zip を GitHub から取ろうとして、新しく入れるときに 404 で止まります。

```sh
composer require "neobit/core:^1.0"
php artisan neobit:publish      # 設定の見本・メールのテンプレート・JS と CSS を写す
```

次からは `composer update` のたびに `neobit:publish` が動くよう、`composer.json` の `scripts` に足します（[settings.md](settings.md) の「見本を写す・更新を取り込む」）。

```json
"post-update-cmd": [
    "@php artisan vendor:publish --tag=laravel-assets --ansi --force",
    "@php artisan neobit:publish --ansi"
],
```

`.gitignore` に `*.pkgnew` を足します。`neobit-publish.json` と `public/vendor/pkg/` は git で管理します。

## 2. 消す

Laravel の `public/robots.txt` を消します。残っていると Apache がそちらを返し、フレームワークの `robots.txt`（[seo.md](seo.md)）が出ません。

## 3. 設定

`.env` と `.env.example`。DB は MariaDB です。

```
APP_NAME=mysite
APP_LOCALE=ja
SITE_NAME="サイトの名前"
MAIL_FROM_NAME="${SITE_NAME}"
DB_CONNECTION=mariadb

# エラーをメールで知らせる最低のレベルと宛先。手元では空にする
ERROR_NOTIFY_LEVEL=
ERROR_NOTIFY_TO=

# 届かなかったメールの戻り先。空なら送信元のアドレスに戻る
MAIL_RETURN_PATH=
```

- `APP_LOCALE` が `ja` でないと、入力のエラーが英語で出ます。日本語の文言はフレームワークが持っているので、案件に写す必要はありません。変えたい文言があるときだけ、そのキーを `lang/ja/validation.php` に書きます。
- そのほかの項目は、[settings.md](settings.md) にあります。

`config/app.php` の時刻を日本にします。

```php
'timezone' => 'Asia/Tokyo',
```

`config/filesystems.php` の `public` の `url` を、`/` で始まるパスにします。`APP_URL` と違う URL で開いたときにも、アップロードしたファイルの URL がずれないようにするためです。

```php
'public' => [
    // ...
    'url' => '/storage',
],
```

`config/logging.php` に、エラーをメールで知らせるチャンネルを足し、`stack` に組み込みます（[error-notify.md](error-notify.md)）。

```php
use Neobit\Core\Operations\ErrorNotifyHandler;

'stack' => [
    'driver' => 'stack',
    // ERROR_NOTIFY_LEVELがあれば、ファイルに書くのと一緒にerror_notifyでメールでも知らせる
    'channels' => array_merge(
        explode(',', (string) env('LOG_STACK', 'single')),
        env('ERROR_NOTIFY_LEVEL') ? ['error_notify'] : [],
    ),
    'ignore_exceptions' => false,
],

'error_notify' => [
    'driver' => 'monolog',
    'handler' => ErrorNotifyHandler::class,
    'level' => env('ERROR_NOTIFY_LEVEL') ?: 'critical',
    'handler_with' => [
        'to' => (string) env('ERROR_NOTIFY_TO', ''),
        // 同じ内容の通知を間引く間隔（分）。0なら間引かない
        'intervalMinutes' => 10,
    ],
],
```

`config/mail.php` に、届かなかったメールの戻り先を足します。書かないと、`.env` に `MAIL_RETURN_PATH` を書いても効きません（[mail.md](mail.md)）。

```php
'return_path' => [
    'address' => env('MAIL_RETURN_PATH'),
],
```

`config/view.php` を作ります。コンパイル済みの画面を、Web の利用者が書けない場所に置くためです（[deploy.md](deploy.md)）。

```php
<?php

return [
    'compiled' => base_path('bootstrap/cache/views'),

    // サーバーではfalseにし、neobit:rebuildが作り直すまでは前の画面を出す。手元はtrueで、直したらすぐ出す
    'check_cache_timestamps' => (bool) env('VIEW_CHECK_CACHE_TIMESTAMPS', true),
];
```

`config/auth.php` に、スタッフのガードとプロバイダーを足します。

```php
'guards' => [
    // ...
    'admin' => [
        'driver' => 'session',
        'provider' => 'admins',
    ],
],

'providers' => [
    // ...
    'admins' => [
        'driver' => 'eloquent',
        'model' => App\Models\Staff::class,
    ],
],
```

`config/neobit.php` で、次の行のコメントを外して値を書きます。

```php
'layouts' => [
    // フレームワークの画面を、案件の管理画面のレイアウトで出す
    'admin' => 'layouts.admin',
],

'operation_log' => [
    // 操作ログに出す、モデルの種類の名前
    'models' => [\App\Enums\AppOperationLogModel::class],

    // 操作ログの画面のルート名。毎朝の報告のメールに、この画面のURLを載せる
    'route' => 'admin.operation-logs.index',
],

'seo' => [
    // 管理画面の「リダイレクト」を使う
    'redirects' => true,
],
```

## 4. 書く

### bootstrap/app.php

```php
<?php

use App\Http\Middleware\EnsureStaffIsManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Neobit\Core\Http\FrameworkMiddleware;
use Neobit\Core\Routing\FrameworkRoutes;
use Psr\Log\LogLevel;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // 死活監視
            FrameworkRoutes::health('/up');

            // 管理画面。URLの頭・名前の頭のadmin.・接続元のIPアドレスの制限・検索に出さないヘッダーを、まとめて付ける
            FrameworkRoutes::admin(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // フレームワークのミドルウェア
        FrameworkMiddleware::register($middleware);

        // ログインが要る画面を未ログインで開いたときと、ログイン画面をログイン済みで開いたときの移動先。
        // ルートの名前の頭 => [ログイン画面, ログイン済みのときの移動先]。どれにも当たらなければdefault
        FrameworkMiddleware::loginRedirects($middleware, [
            'admin.' => ['admin.login', 'admin.dashboard'],
        ], default: ['admin.login', 'admin.dashboard']);

        // ルートで使う短い名前。1回の呼び出しにまとめて書く
        $middleware->alias([
            'acl.manager' => EnsureStaffIsManager::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 処理されなかった例外は、処理が止まった障害としてcriticalで記録する。
        // エラーの通知の範囲を、Log::error()で書く運用の支障と分けて選べるようにするため
        $exceptions->level(Throwable::class, LogLevel::CRITICAL);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

- Laravel の見本にある `health: '/up'` は消します。`FrameworkRoutes::health()` が代わりになります（[structure.md](structure.md)）。
- 個人会員のあるサイトは、`default:` を会員のログイン画面とマイページにします。会員の種類ごとの書き方は [login.md](login.md) にあります。
- 固定ページのあるサイトは、`then:` の最後で `routes/pages.php` を読みます（[structure.md](structure.md)）。
- 何のミドルウェアがどの順で掛かるかは、[structure.md](structure.md) の「フレームワークのミドルウェア」にあります。

### app/Providers/AppServiceProvider.php

```php
<?php

namespace App\Providers;

use App\Models\Staff;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * アプリ全体の設定を、起動のときに行う。書くのは、このサイトで決めるものだけ。
 */
class AppServiceProvider extends ServiceProvider
{
    /** 起動のときの設定 */
    public function boot(): void
    {
        // モデルの短い名前。DBの「誰の行か」の列や、操作ログの種類に使う。
        // 載っていないモデルを使うと例外で止まるので、モデルを足したらここにも足す
        Relation::enforceMorphMap([
            'staff' => Staff::class,
        ]);
    }
}
```

次のものは、フレームワークの `NeobitServiceProvider` が行います。

- ログインとログアウトを操作ログに残す（[operation-log.md](operation-log.md)）
- 信頼するプロキシ（`.env` の `TRUSTED_PROXIES`。[settings.md](settings.md)）
- ログイン後の管理画面の回数の制限 `admin-screen`（[operation-log.md](operation-log.md)）
- 古い方式のパスワードの照合 `eloquent-legacy`（[legacy-password.md](legacy-password.md)）
- モデルの短い名前 `redirect`（[redirect.md](redirect.md)）
- パスキーのパッケージのルートを止め、モデルを差し替える（[two-factor.md](two-factor.md)）

`admin-screen` のように名前の付いたものは、`AppServiceProvider` に同じ名前で書くと、案件の書いたほうになります。

### public/index.php

全体を、次のものに置き換えます。入口の見張り（[ip-block.md](ip-block.md)）と、公開ディレクトリの HTML（[public-files.md](public-files.md)）のためです。

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Neobit\Core\Http\PublicFiles;

define('LARAVEL_START', microtime(true));

// IPブロックとアクセス制限を、Laravelを起動する前に判断する（Neobit\Core\Security\Gatekeeper）。
// 止めるときは、ここで応答を返して終わる。見張りのファイルが無ければ、後ろのLaravelが判断する。
// 古い.phpと同じ場所で動くので、変数の名前はneobitで始めて、ぶつからないようにする
define('NEOBIT_GATEKEEPER_STATE', __DIR__.'/../storage/app/gatekeeper/state.json');
if (is_file($neobitGatekeeper = __DIR__.'/../vendor/neobit/core/gatekeeper.php')) {
    require $neobitGatekeeper;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// 公開ディレクトリに実在するHTMLと古いPHPを、Laravelを起動せずに返す（Neobit\Core\Http\PublicFiles）。
// 古いPHPは、グローバルの場所で動かす
if (is_file($neobitPublicFiles = __DIR__.'/../vendor/neobit/core/src/Http/PublicFiles.php')) {
    require $neobitPublicFiles;
    $neobitPublicScript = PublicFiles::serve(__DIR__, dirname(__DIR__));
    if ($neobitPublicScript !== null) {
        require $neobitPublicScript;

        return;
    }
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
```

### routes/admin.php

```php
<?php

use App\Http\Controllers\Admin\AuthSessionController;
use Illuminate\Support\Facades\Route;
use Neobit\Core\Routing\FrameworkRoutes;

/**
 * 管理画面のルート。URLの頭・ルート名の頭のadmin.・接続元のIPアドレスの制限は、
 * bootstrap/app.phpのFrameworkRoutes::admin()が付ける。
 */

// ログインしていないスタッフ
Route::middleware('guest:admin')->group(function () {
    Route::get('/login', [AuthSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthSessionController::class, 'store'])->name('login.store');
});

// ログインの2段階目
Route::get('/login/verify', [AuthSessionController::class, 'showVerification'])->name('login.verify');
Route::post('/login/verify', [AuthSessionController::class, 'verifyCode'])->name('login.verify.confirm');

// ログイン中のスタッフ
Route::middleware(['auth:admin', 'auth.session', 'throttle:admin-screen'])->group(function () {
    Route::view('/', 'admin.dashboard')->name('dashboard');
    Route::post('/logout', [AuthSessionController::class, 'destroy'])->name('logout');

    // 管理者だけ
    Route::middleware('acl.manager')->group(function () {
        // フレームワークの画面。使わない画面は、その行を消す
        FrameworkRoutes::codes('/codes');
        FrameworkRoutes::ipBlocks('/ip-blocks');
        FrameworkRoutes::accessRestriction('/access-restriction');
        FrameworkRoutes::basicAuth('/basic-auth');
        FrameworkRoutes::fileWatch('/file-watch');
        FrameworkRoutes::seoSettings('/seo-settings');
        FrameworkRoutes::redirects('/redirects');
        FrameworkRoutes::operationLogs('/operation-logs');
    });
});
```

### routes/console.php

定期的な処理です。サーバーの cron の設定は [scheduler.md](scheduler.md) にあります。

```php
<?php

use Illuminate\Support\Facades\Schedule;
use Neobit\Core\Console\CleanupTemporaryData;
use Neobit\Core\Console\ReportOperationLogs;

// 一時データの後片付け。24時間を過ぎた一時ファイルが、遅くとも1時間以内に消えるよう、1時間ごとに動かす
Schedule::command(CleanupTemporaryData::class)->hourly()->withoutOverlapping();

// 操作ログの報告。毎朝、前の日の分を、気になる点があったときだけ管理者へメールで送る
Schedule::command(ReportOperationLogs::class)->dailyAt('08:00');

// キューに積んだジョブを送る係。毎分動かし、積まれているものが無くなったら止まる
Schedule::command('queue:work', ['--stop-when-empty', '--max-time=50', '--sleep=0'])->everyMinute()->withoutOverlapping();
```

## 5. 見本のサイトから写す

スタッフのログインと管理画面の外枠は、案件ごとに手を入れるので、フレームワークには入っていません。見本のサイト（memsys）から写します。

| ファイル | 写した後にすること |
|---|---|
| `public/.htaccess` | そのまま使う |
| `app/Enums/StaffAcl.php`・`app/Models/Staff.php`・`database/migrations/` の `create_t_staffs_table` | スタッフの権限と項目を、案件に合わせる |
| `app/Enums/AppOperationLogModel.php` | 案件にあるモデルだけにする。管理画面だけなら `Staff` と `Redirect` |
| `app/Http/Middleware/EnsureStaffIsManager.php` | 管理者でない人が開いたときの動きを決める。見本は自分の情報の編集画面（`admin.staff.edit`）へ移すので、スタッフの画面をまだ作っていなければ、`abort_unless($staff->isManager(), 403);` にする |
| `app/Http/Controllers/Admin/AuthSessionController.php` | パスキーを使わないなら、`PasskeyLogin` の `use`・`PASSKEY_GUARD`・`passkeyRedirectUrl()` を消す |
| `resources/views/layouts/admin.blade.php`・`resources/views/admin/_menu.blade.php` | メニューを、案件にある画面だけにする |
| `resources/views/admin/dashboard.blade.php`・`resources/views/admin/auth/` の `login`・`login-verify` | そのまま使う |
| `database/seeders/StaffSeeder.php` | 最初の管理者。ログインID とパスワードを、必ず案件のものに書き換える |

写したら、テーブルとスタッフを作ります。

```sh
php artisan migrate
php artisan db:seed --class=StaffSeeder
```

## 6. 確かめる

`bootstrap/app.php` の1行を書き忘れると、エラーにならずに守りだけが抜けます。次の表の応答が返ることを確かめます。Apache を通さない手元では、`php artisan serve` で開きます。

| 開く URL・コマンド | 返るもの | 違うときに見るところ |
|---|---|---|
| `/up` | `up` だけのテキスト（200） | `FrameworkRoutes::health()` |
| `/` | 応答のヘッダーに `X-Frame-Options` がある | `FrameworkMiddleware::register()` |
| `/app/admin/login/`（末尾に「/」） | `/app/admin/login` へ 301 で移る | `FrameworkMiddleware::register()` |
| `/index.php/news` | 404 | `public/index.php` の `gatekeeper.php` |
| `/robots.txt` | `Disallow: /` の行がある。本番（`APP_ENV=production`）では `Sitemap:` の行がある | `public/robots.txt` が残っていないか |
| `/no-such-page` | 日本語の「ページが見つかりません」（404） | `composer.json` に `neobit/core` があるか |
| `/app/admin`（ログインしていない） | `/app/admin/login` へ移る | `FrameworkMiddleware::loginRedirects()` |
| `/app/admin/login` | 応答のヘッダーに `X-Robots-Tag: noindex, nofollow` がある | `FrameworkRoutes::admin()` |
| ログイン画面で、何も入れずに送る | 「この項目は必須です。」 | `.env` の `APP_LOCALE` |
| ログインして「操作ログ」を開く | 今のログインの行がある | `AppServiceProvider` と `config/neobit.php` の `operation_log` |
| `php artisan route:list --path=passkeys/` | フレームワークを入れただけなら、`Your application doesn't have any routes matching the given criteria.` と出る | `NeobitServiceProvider` が読まれているか（`php artisan package:discover`） |
| `php artisan route:list --path=app/admin -v` | どの行にも `RestrictAdminAccess` がある | `FrameworkRoutes::admin()` |

応答のヘッダーは `curl -I` で見られます。サーバーへ置くときの手順は [deploy.md](deploy.md) にあります。

---

[利用ガイドへ戻る](../guide.md)
