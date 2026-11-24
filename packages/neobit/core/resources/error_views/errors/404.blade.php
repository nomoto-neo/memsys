{{-- 404：ページが無いとき。IPブロックで止めているIPアドレスに返す404（入口の見張りが前もって作る画面）も、これになる。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '404')
@section('heading', 'ページが見つかりません')
