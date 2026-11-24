{{-- 番号の画面が無い500番台のエラーのとき。番号は、起きたエラーの番号を出す --}}
@extends('neobit::layouts.error')

@section('code', (string) $exception->getStatusCode())
@section('heading', 'エラーが発生しました')
