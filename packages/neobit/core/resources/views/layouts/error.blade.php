{{--
    エラーの画面とメンテナンスの画面の共通の形。白い背景の真ん中に、番号・見出し・小さい文を縦に並べる。
    セクション code（番号）・heading（見出し）・message（小さい文。無くてよい）を受け取る。

    DBが落ちたときやDBを止めている間も出せるよう、サイトのレイアウトを継承しない1枚のHTMLにしている。
    DB・セッション・ログイン中の人の情報は使わない。CSSも画面の中に書き、外のCDNは読まない。
    外のサーバーが落ちていても崩れず、使っている部品の手がかりも出さないため。
    見た目を変えるときは、アプリの resources/views/vendor/neobit/layouts/error.blade.php に同じ名前で置いて上書きする。
--}}
@php($siteName = (string) config('neobit.site.name'))
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('heading'){{ $siteName !== '' ? ' - '.$siteName : '' }}</title>
    <style>
        html, body { height: 100%; margin: 0; }
        body {
            display: flex;
            flex-direction: column;
            background: #fff;
            color: #1f2328;
            font-family: "Hiragino Sans", "Hiragino Kaku Gothic ProN", "Noto Sans JP", "Yu Gothic UI", "Meiryo", sans-serif;
            line-height: 1.7;
        }
        main {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 24px 16px;
            text-align: center;
        }
        .code { font-size: 2rem; font-weight: 600; line-height: 1; color: #b4b9c1; letter-spacing: .02em; }
        h1 { margin: 0; font-size: 1.25rem; font-weight: 400; }
        .message { margin: 0; font-size: .85rem; color: #5b6474; }
        footer { padding: 12px; text-align: center; font-size: .7rem; color: #9aa0a8; }
    </style>
</head>
<body>
<main>
    <div class="code">@yield('code')</div>
    <h1>@yield('heading')</h1>
    @hasSection('message')
        <p class="message">@yield('message')</p>
    @endif
</main>
@if ($siteName !== '')
    <footer>&copy; {{ $siteName }}</footer>
@endif
</body>
</html>
