{{--
    メンテナンス中の画面。サイト（訪問者画面）のアクセス制限（管理画面の「アクセス制限」）で、
    入ってよいIPアドレスのほかから開かれたときに出す（Neobit\Core\Http\Middleware\RestrictSiteAccess）。
    公開前のデモの運用のときも、この画面が出る。php artisan down のときの503も、この画面になる。

    DBを止めている間も出せるよう、サイトのレイアウトではなく、エラーの画面と同じ1枚の形（neobit::layouts.error）を使う。
    文言を変えるときは、アプリの resources/views/vendor/neobit/maintenance.blade.php に同じ名前で置いて上書きする。
--}}
@extends('neobit::layouts.error')

@section('code', '503')
@section('heading', 'ただいまメンテナンス中です')
@section('message', 'しばらくお待ちください。')
