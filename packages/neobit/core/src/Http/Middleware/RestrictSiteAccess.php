<?php

namespace Neobit\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Neobit\Core\Security\Gatekeeper;
use Neobit\Core\Security\GatekeeperState;
use Symfony\Component\HttpFoundation\Response;

/**
 * サイト（訪問者画面）を、決めたIPアドレスからだけ開けるようにするミドルウェア。公開前のデモの運用と、
 * メンテナンスの間に使う。制限を掛けるか・通すIPアドレスは、管理画面の「アクセス制限」で決める
 * （Neobit\Core\Security\AccessRestriction）。
 *
 * 判断するのはサイトの一覧だけで、管理画面の一覧は見ない。管理画面を使う人も、メンテナンス中のサイトを開くには、
 * サイトの一覧に書く。
 *
 * 入ってよいIPアドレスのほかから開かれたら、メンテナンス中の画面
 * （neobit::maintenance）を503で返す。503にするのは、一時的に止めていることを
 * 検索エンジンに伝えて、登録を消されないようにするため。
 * 画面はDBもセッションも使わない1枚のHTMLなので、DBを止めている間も出せる。
 * ルートが無いURLでも同じ画面を出すので、全体のミドルウェアに足している（Neobit\Core\Http\FrameworkMiddleware）。
 *
 * 制限の間も通すパスは、アプリが設定のneobit.security.maintenance_open_pathsに書く。管理画面（設定のneobit.route.admin_pathの下）と、
 * アップロードしたファイル（uploads/*）は、書かなくてもいつも通す。管理画面には管理画面の制限（RestrictAdminAccess）だけを掛けるためと、
 * 管理画面の入力や詳細でファイルを出すため。ファイルのルートは、見せてよい人かを自分で確かめるので、通しても見られる人は変わらない。
 * Apacheが直接返すファイル（公開ディレクトリのJS・CSS・画像と、public/storage/）は、ここを通らないので止まらない。
 * コマンドも通らないので、スケジューラーとキューは、制限の間も動く。
 *
 * 判断は、入口の見張りと同じもの（Neobit\Core\Security\Gatekeeper）を使う。見張りが掛かっていない環境や、
 * 見張りの状態のファイルが古いときの保険になる。
 */
class RestrictSiteAccess
{
    /** メンテナンス中の画面のビュー。入口の見張りが返す画面も、このビューから作る（GatekeeperState） */
    public const VIEW = 'neobit::maintenance';

    /** 制限の間も、設定に関係なくいつも通すパス。アップロードしたファイル（UploadedFileController）のルート。管理画面の下は、exceptPaths()が足す */
    private const ALWAYS_OPEN_PATHS = ['uploads/*'];

    /**
     * 制限の間も通すパスの全部。設定のmaintenance_open_pathsに、管理画面の下とアップロードしたファイルを足す。
     * 入口の見張りにも書き出す（GatekeeperState）。
     *
     * @return string[]
     */
    public static function exceptPaths(): array
    {
        $admin = GatekeeperState::adminPath();

        return [...(array) config('neobit.security.maintenance_open_paths', []), ...self::ALWAYS_OPEN_PATHS, $admin, $admin.'/*'];
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (Gatekeeper::opensSite(GatekeeperState::build(), $request->decodedPath(), (string) $request->ip())) {
            return $next($request);
        }

        return response()->view(self::VIEW, [], Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
