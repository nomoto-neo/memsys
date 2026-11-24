{{-- 419：フォームを開いてから時間がたち、送信の合言葉（CSRFトークン）が切れたとき。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '419')
@section('heading', '有効期限が切れました')
@section('message', '前の画面に戻り、再読み込みしてから再度お試しください。')
