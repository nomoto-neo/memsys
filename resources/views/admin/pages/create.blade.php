@extends('layouts.admin')

{{--
    本文のエディタ（SunEditor）に要るものを、この画面だけで<head>に足す。
    layouts/admin.blade.phpの@stack('head-extra')に入る。
    CSRFトークンの<meta>は、エディタに挿入した画像のアップロードが読む。
    SunEditorの本体・見た目のCSS・日本語の言語ファイルはCDNから読み込み、wysiwyg_suneditor.jsはその後に置く。
--}}
@push('head-extra')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- SunEditor --}}
    <link href="https://cdn.jsdelivr.net/npm/suneditor@3.3.3/dist/suneditor.min.css" rel="stylesheet" integrity="sha384-IMZIeY98bvCHTmpZjlRi6AmVK53d8djAjSNN00E7MAgnduex6dnFP+iKeqLMfUN4" crossorigin="anonymous">
    <script src="https://cdn.jsdelivr.net/npm/suneditor@3.3.3/dist/suneditor.min.js" integrity="sha384-+DNGn9n/cx6z4aitvza0IT14sQIAa0eutzFK+3Bi0Y8wlAmUl7jz8+2KKi64Pznm" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/suneditor@3.3.3/src/langs/ja.js" integrity="sha384-xBFQPwu0bnjDqdeyUM8aOM4x8b2rf4AfYjtBYGGA2/TeYDvng9VEWbra2rO+ZuMH" crossorigin="anonymous"></script>
    <script type="module" src="{{ asset_ts('vendor/pkg/js/wysiwyg_suneditor.js') }}"></script>
@endpush

@section('content')
<div class="card">
    <div class="card-header">固定ページ 新規登録</div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.pages.confirm.store') }}">
            @csrf

            @include('admin.pages._fields', [
                'input' => $input,
                'readonly' => '',
                'disabled' => '',
                'required' => $required,
            ])

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">確認する</button>
                <a href="{{ route('admin.pages.index') }}" class="btn btn-outline-secondary">キャンセル</a>
            </div>
        </form>
    </div>
</div>
@endsection
