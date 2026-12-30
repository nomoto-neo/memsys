@section('title', 'パスキー')
{{-- ログイン中の担当者のパスキーの一覧・登録・削除。中身は個人会員・スタッフと同じ部分ビュー --}}
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('company._common_head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- パスキー（@simplewebauthn/browser） --}}
    <script src="https://cdn.jsdelivr.net/npm/@simplewebauthn/browser@13.3.0/dist/bundle/index.umd.min.js" integrity="sha384-DnjEgzmDuatj/e2GTxbXmPijf7QyPvp8oAnvlWOqOqfMGekoIyImmgeJ+CxrALC7" crossorigin="anonymous"></script>
    <script type="module" src="{{ asset_ts('vendor/pkg/js/passkeys.js') }}"></script>
</head>
<body class="bg-light">
@include('company._common_header')

<div class="container" style="max-width: 1000px;">
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    パスキー
                    <a href="{{ route('company.mypage') }}" class="btn btn-sm btn-outline-secondary">マイページへ戻る</a>
                </div>
                <div class="card-body">
                    @include('neobit::_passkeys')
                </div>
            </div>
        </div>
    </div>
</div>

@include('company._common_footer')
</body>
</html>
