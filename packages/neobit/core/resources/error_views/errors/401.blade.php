{{-- 401：ログインしていない人が、ログインの要る画面を開いたとき。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '401')
@section('heading', 'ログインが必要です')
