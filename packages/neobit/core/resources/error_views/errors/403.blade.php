{{-- 403：権限の無い画面を開いたとき。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '403')
@section('heading', 'このページは表示できません')
