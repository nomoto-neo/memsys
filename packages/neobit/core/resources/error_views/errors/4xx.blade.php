{{-- 405（受け付けないメソッド）など、番号の画面が無い400番台のエラーのとき。番号は、起きたエラーの番号を出す --}}
@extends('neobit::layouts.error')

@section('code', (string) $exception->getStatusCode())
@section('heading', 'このページは表示できません')
