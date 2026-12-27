<?php

namespace Neobit\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Neobit\Core\Security\Gatekeeper;
use Symfony\Component\HttpFoundation\Response;

/**
 * ブラウザに守り方を伝えるヘッダーを、全部の応答に付けるミドルウェア。
 *
 * ほかのサイトへの埋め込みを使った攻撃（クリックジャッキング）などを、ブラウザの側で防がせる。
 * エラーの画面やファイルのダウンロードにも付けるので、全体のミドルウェアに足している
 * （Neobit\Core\Http\FrameworkMiddleware）。
 * ヘッダーの中身は、Laravelを通らない応答（入口の見張りと公開ディレクトリのファイル）とそろえるため、
 * Neobit\Core\Security\Gatekeeperの定数を使う。
 *
 * HTTPSだけで開かせる指定（Strict-Transport-Security）は、HTTPSで届いたリクエストにだけ返す。
 * HTTPで動かす手元の開発環境では出ないので、環境ごとの切り替えは要らない。
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (Gatekeeper::SECURITY_HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        // HTTPSかどうかは、信頼するプロキシを置いていれば、そのプロキシのヘッダーから決まる
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', Gatekeeper::HSTS);
        }

        return $response;
    }
}
