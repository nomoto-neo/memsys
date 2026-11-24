{{-- 500：サーバーの中でエラーが起きたとき。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '500')
@section('heading', 'エラーが発生しました')
