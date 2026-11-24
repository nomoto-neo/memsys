{{-- 429：回数の制限を超えたとき。共通の形は neobit::layouts.error --}}
@extends('neobit::layouts.error')

@section('code', '429')
@section('heading', '時間を置いて再度お試しください')
