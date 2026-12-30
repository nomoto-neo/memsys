@section('title', 'パスキー')
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('_common_head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- パスキー（@simplewebauthn/browser） --}}
    <script src="https://cdn.jsdelivr.net/npm/@simplewebauthn/browser@13.3.0/dist/bundle/index.umd.min.js" integrity="sha384-DnjEgzmDuatj/e2GTxbXmPijf7QyPvp8oAnvlWOqOqfMGekoIyImmgeJ+CxrALC7" crossorigin="anonymous"></script>
    <script type="module" src="{{ asset_ts('vendor/pkg/js/passkeys.js') }}"></script>
</head>
<body class="bg-light">
@include('_common_header')

<div class="container" style="max-width: 1000px;">
    @include('neobit::_breadcrumbs')
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    パスキー
                    <a href="{{ route('mypage') }}" class="btn btn-sm btn-outline-secondary">マイページへ戻る</a>
                </div>
                <div class="card-body">
                    @include('neobit::_passkeys')
                </div>
            </div>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
