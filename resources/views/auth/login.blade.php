@section('title', 'ログイン')
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('_common_head')
    {{-- パスキーでのログインのボタンを出すときだけ読み込む --}}
    @if (Route::has('login.passkey'))
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- パスキー（@simplewebauthn/browser） --}}
        <script src="https://cdn.jsdelivr.net/npm/@simplewebauthn/browser@13.3.0/dist/bundle/index.umd.min.js" integrity="sha384-DnjEgzmDuatj/e2GTxbXmPijf7QyPvp8oAnvlWOqOqfMGekoIyImmgeJ+CxrALC7" crossorigin="anonymous"></script>
        <script type="module" src="{{ asset_ts('vendor/pkg/js/passkeys.js') }}"></script>
    @endif
</head>
<body class="bg-light">
@include('_common_header')

<div class="container" style="max-width: 1000px;">
    @include('neobit::_breadcrumbs')
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-6">
        <h1 class="h3 mb-4">ログイン</h1>

        <form method="POST" action="{{ route('login.store') }}">
            @csrf

            <div class="mb-3">
                <label class="form-label">メールアドレス</label>
                <input type="email" name="email" value="{{ old('email') }}"
                       class="form-control">
                <div class="invalid-feedback" data-item="email">{{ $errors->first('email') }}</div>
            </div>

            <div class="mb-3">
                <label class="form-label">パスワード</label>
                <input type="password" name="password"
                       class="form-control">
                <div class="invalid-feedback" data-item="password">{{ $errors->first('password') }}</div>
            </div>

            <div class="mb-3 form-check">
                <input type="checkbox" name="remember" value="1" class="form-check-input" id="remember">
                <label class="form-check-label" for="remember">ログイン状態を保持する</label>
            </div>

            <button type="submit" class="btn btn-primary">ログイン</button>
        </form>

        {{-- パスキーでのログイン。routes/web.phpにlogin.passkeyのルートがあるときだけ出す
             （ボタンの動きはvendor/neobit/core/resources/js/passkeys.js。「ログイン状態を保持する」の
             チェックも一緒に送る）。 --}}
        @if (Route::has('login.passkey'))
            <div class="mt-4 pt-3 border-top passkey_login" hidden
                 data-options-url="{{ route('login.passkey.options') }}"
                 data-submit-url="{{ route('login.passkey') }}"
                 data-remember="remember">
                <button type="button" class="btn btn-outline-primary">パスキーでログイン</button>
                <div class="text-danger small mt-2 passkey_message"></div>
            </div>
        @endif

        <p class="mt-3">
            <a href="{{ route('password.forgot') }}">パスワードをお忘れの方はこちら</a>
        </p>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
