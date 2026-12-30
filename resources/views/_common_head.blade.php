{{--
    訪問者と会員の画面の<head>の共通部分。どの画面も、<head>の最初に@includeする。
    その画面だけのCSSとJavaScriptは、画面の側で、この部品の後に直接書く。後に読むほうが、共通のCSSを上書きできるため。
    本文や部品の中で@push('head-extra')と書いても、<head>はもう出た後なので効かない。
--}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- タイトル・説明文・OGP・構造化データ。記事の詳細ではコントローラーが渡した記事から、ほかの画面では
         管理画面の「SEO設定」・@section('title')・サイトの既定（config/neobit.phpのseo）から決まる --}}
    @include('neobit::_seo_head')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    {{-- フレームワークの全体の CSS・JS。neobit:publish が public/vendor/pkg/ に写したもの。
         差し替えた後に古いファイルが使われないよう、更新日時（?ts=）を付けて読み込む --}}
    <link href="{{ asset_ts('vendor/pkg/css/global.css') }}" rel="stylesheet">
    <script type="module" src="{{ asset_ts('vendor/pkg/js/global.js') }}"></script>
    {{-- jQuery。使うときはこのBladeコメントを外す（summernoteを使う場合は必須）
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous"></script>
    --}}
