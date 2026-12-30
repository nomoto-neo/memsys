{{--
    処理結果のメッセージ。コントローラーが->with('status', '...')・->with('error', '...')で渡したものを出す。
    訪問者・会員・企業会員のどの画面も、本文の上に@includeする。
--}}
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    {{-- パスキーの登録の案内。パスワードでログインした直後に、1回だけ出る --}}
    @include('neobit::_passkey_suggest')
