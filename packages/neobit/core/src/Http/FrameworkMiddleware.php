<?php

namespace Neobit\Core\Http;

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Neobit\Core\Auth\LoginRedirect;
use Neobit\Core\Http\Middleware\AjaxFormResponse;
use Neobit\Core\Http\Middleware\ApplyRedirects;
use Neobit\Core\Http\Middleware\NormalizeInput;
use Neobit\Core\Http\Middleware\RejectBlockedIp;
use Neobit\Core\Http\Middleware\RestrictAdminAccess;
use Neobit\Core\Http\Middleware\RestrictSiteAccess;
use Neobit\Core\Http\Middleware\RunScheduleOnRequest;
use Neobit\Core\Http\Middleware\SecurityHeaders;

/**
 * フレームワークのミドルウェアを、案件のbootstrap/app.phpから1行で組み込むためのクラス。
 * フレームワークの側でミドルウェアを足しても、案件のコードを直さなくて済むようにするため。
 * 順番に意味があるので、案件ごとに並べさせず、ここで決める。
 *
 *     ->withMiddleware(function (Middleware $middleware) {
 *         FrameworkMiddleware::register($middleware);
 *         FrameworkMiddleware::loginRedirects($middleware, [
 *             'admin.' => ['admin.login', 'admin.dashboard'],
 *         ], default: ['login', 'mypage']);
 *     })
 *
 * サービスプロバイダーから自動で足すことはしない。何を組み込んでいるかを、案件のコードから見えるようにするため。
 * ここでは$middleware->alias()を呼ばない。Laravelのalias()は呼ぶたびに前の登録を捨てるので、案件の登録と打ち消し合うため。
 */
final class FrameworkMiddleware
{
    /**
     * フレームワークのミドルウェアを全部足す。全体に掛けるものは、書いた順に通る。
     * ルートの無いURLやエラーの画面にも効かせるものは、画面のグループ（web）ではなく全体に足している。
     */
    public static function register(Middleware $middleware): void
    {
        $middleware->append([
            // IPブロック管理で止めているIPアドレスに404を返し、存在しないURLへのアクセスが多いIPアドレスを自動で止める。
            // 本当のIPアドレスで判断するよう、信頼するプロキシの処理より後ろに通る
            RejectBlockedIp::class,

            // cronの動かないサーバー（.envのCRON_ENABLED=false）で、サイトへのアクセスを契機に予定を動かす
            RunScheduleOnRequest::class,

            // ブラウザに守り方を伝えるヘッダーを付ける
            SecurityHeaders::class,

            // 訪問者画面を、管理画面の「アクセス制限」で決めたIPアドレスからだけ開けるようにする。
            // メンテナンス中の画面にもヘッダーが付くよう、SecurityHeadersの後ろに置く
            RestrictSiteAccess::class,

            // 管理画面の「リダイレクト」で登録した古いURLを移す。当たらず末尾が/なら、/を外したURLへ移す。
            // リダイレクトを使わないサイトでも、末尾の/を外す働きのために要る
            ApplyRedirects::class,
        ]);

        $middleware->web(append: [
            // 画面を読み直さずに送るフォーム（ajax_submit）への返事を、JSONに読み替える。セッションを使う
            AjaxFormResponse::class,

            // 入力された文字の、全角と半角の揺らぎをそろえる。コントローラーの定数を見てそろえない項目を決めるので、
            // ルートが決まった後に通るところに足す
            NormalizeInput::class,
        ]);

        // 管理画面のIPアドレスの制限（FrameworkRoutes::admin()が付ける）は、ログインの確かめより先に通す。
        // 後だと、入ってよいIPアドレスのほかから開いたときに、404ではなくログイン画面へ回してしまうため
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: RestrictAdminAccess::class,
        );
    }

    /**
     * ログインが要る画面を未ログインで開いたときの移動先と、ログイン画面をログイン済みで開いたときの移動先を決める。
     * どの種類の画面かは、ルートの名前の頭で見分ける。
     * 開こうとした画面は、ここで覚えておき、ログインの後でそこへ戻す（Neobit\Core\Auth\LoginRedirect）。
     *
     * @param  array<string, array{string, string}>  $routes  ルートの名前の頭 => [ログイン画面, ログイン済みのときの移動先]。どちらもルートの名前
     * @param  array{string, string}  $default  どの頭にも当たらないときの組
     */
    public static function loginRedirects(Middleware $middleware, array $routes, array $default): void
    {
        $routesFor = function (Request $request) use ($routes, $default): array {
            foreach ($routes as $prefix => $names) {
                if (str_starts_with((string) $request->route()?->getName(), $prefix)) {
                    return $names;
                }
            }

            return $default;
        };

        $middleware->redirectGuestsTo(function (Request $request) use ($routesFor): string {
            LoginRedirect::remember($request);

            return route($routesFor($request)[0]);
        });

        $middleware->redirectUsersTo(fn (Request $request): string => route($routesFor($request)[1]));
    }
}
