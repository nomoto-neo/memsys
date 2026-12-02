@extends('layouts.admin')

@section('content')
<div class="card">
    <div class="card-header">企業会員編集</div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.companies.confirm.update', $company) }}">
            @csrf
            @method('PATCH')
            {{-- ほかの画面での更新を見つけるための値（FormFlow） --}}
            <input type="hidden" name="__form_hash" value="{{ $input['__form_hash'] }}">

            @include('admin.companies._fields', [
                'isCreate' => false,
                'input' => $input,
                'company' => $company,
                'readonly' => '',
                'disabled' => '',
                'required' => $required,
            ])

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">確認する</button>
                <a href="{{ route('admin.companies.index', ['back']) }}#id{{ $company->id }}" class="btn btn-outline-secondary">キャンセル</a>
            </div>
        </form>
    </div>
</div>
@endsection
