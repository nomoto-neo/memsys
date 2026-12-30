{{--
    企業会員の画面の<head>の共通部分。どの画面も、<head>の最初に@includeする。
    その画面だけのCSSとJavaScriptを足す書き方は、訪問者の側の_common_headと同じ。
--}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '企業会員') - {{ config('neobit.site.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    {{-- フレームワークの全体の CSS・JS。neobit:publish が public/vendor/pkg/ に写したもの。
         差し替えた後に古いファイルが使われないよう、更新日時（?ts=）を付けて読み込む --}}
    <link href="{{ asset_ts('vendor/pkg/css/global.css') }}" rel="stylesheet">
    <script type="module" src="{{ asset_ts('vendor/pkg/js/global.js') }}"></script>
