@extends('layouts.app')

@section('title', $page->title.' - '.config('neobit.site.name'))

{{-- 本文を、エディタの中と同じ見た目で表示するためのCSS。layouts/app.blade.phpの@stack('head-extra')に入る --}}
@push('head-extra')
    <link href="https://cdn.jsdelivr.net/npm/suneditor@3.3.3/dist/suneditor-contents.min.css" rel="stylesheet" integrity="sha384-zE97UsWNINiMUzzyqEsCR2ZNwvJw3X8QcXa7wdQ1evU1jIW5PutvvE38U1ClrDgW" crossorigin="anonymous">
    <link href="{{ asset_ts('vendor/pkg/css/wysiwyg_suneditor_content.css') }}" rel="stylesheet">
@endpush

@section('content')
<h1 class="h4 mb-3">{{ $page->title }}</h1>

<div class="card">
    <div class="card-body">
        {{--
            本文はSunEditorで入力したHTMLなので、{!! !!}で出す。必ずsafe_html()で、許可していない
            タグと属性を取り除いてから出す（Neobit\Core\Upload\HtmlSanitizer）。保存のときにも同じ処理を
            掛けているが、DBを直接書き換えた本文があっても安全に出せるよう、表示のときにも掛ける。
            class="sun-editor-editable"は、SunEditorの表示用のCSSが効く印。
        --}}
        <div class="wysiwyg-content sun-editor-editable">
            {!! safe_html($page->body) !!}
        </div>
    </div>
</div>
@endsection
