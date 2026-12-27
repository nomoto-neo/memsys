<?php

use App\Http\Middleware\EnsureCompanyIsApproved;
use App\Http\Middleware\EnsureStaffIsManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Neobit\Core\Http\FrameworkMiddleware;
use Neobit\Core\Routing\FrameworkRoutes;
use Psr\Log\LogLevel;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // 死活監視。Laravelのhealth: '/up'と同じ働きで、Bladeの画面を使わない（Neobit\Core\Routing\FrameworkRoutes）
            FrameworkRoutes::health('/up');

            // 企業会員の画面。共通部品が、company.の名前の決まりからルートを作る
            Route::middleware('web')
                ->prefix('company')
                ->name('company.')
                ->group(base_path('routes/company.php'));

            // 管理画面。URLの頭・名前の頭のadmin.・接続元のIPアドレスの制限・検索に出さないヘッダーを、まとめて付ける
            FrameworkRoutes::admin(base_path('routes/admin.php'));

            // 固定ページ。/を含むURLも受けるので、どのルートにも当たらなかったURLだけを受けるよう、最後に読む
            Route::middleware('web')
                ->group(base_path('routes/pages.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // フレームワークのミドルウェア。IPブロック・アクセス制限・守りのヘッダー・リダイレクト・入力の文字の整えなど。
        // 中身と順番は、Neobit\Core\Http\FrameworkMiddlewareにある
        FrameworkMiddleware::register($middleware);

        // ログインが要る画面を未ログインで開いたときと、ログイン画面をログイン済みで開いたときの移動先。
        // ルートの名前の頭 => [ログイン画面, ログイン済みのときの移動先]。どれにも当たらなければ個人会員
        FrameworkMiddleware::loginRedirects($middleware, [
            'admin.' => ['admin.login', 'admin.dashboard'],
            'company.' => ['company.login', 'company.mypage'],
        ], default: ['login', 'mypage']);

        // お知らせメールの配信停止は、CSRFトークンを確かめない。メールソフトの「登録解除」の
        // ボタンから、トークンの無いPOSTが届くため。本人のメールから来たことは、URLの署名で
        // 確かめる（App\Services\MailUnsubscribe）
        $middleware->preventRequestForgery(except: ['mail/unsubscribe']);

        // 'manager'という短い名前で、ルート定義からEnsureStaffIsManagerを
        // 呼べるようにする登録。routes/admin.php側のRoute::middleware('acl.manager')が
        // これを見に行く（詳しくはEnsureStaffIsManager::class参照）。
        $middleware->alias([
            'acl.manager' => EnsureStaffIsManager::class,
            // 企業会員の画面を、承認済みの企業の担当者だけに使わせる
            'company.approved' => EnsureCompanyIsApproved::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 処理されなかった例外は、処理が止まった障害としてcriticalで記録する。
        // Log::error()で書く運用の支障と分けて、エラーの通知の範囲を選べるようにするため
        $exceptions->level(Throwable::class, LogLevel::CRITICAL);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
