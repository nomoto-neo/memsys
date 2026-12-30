@section('title', 'パスワードをお忘れの方')
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('_common_head')
</head>
<body class="bg-light">
@include('_common_header')

<div class="container" style="max-width: 1000px;">
    @include('neobit::_breadcrumbs')
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">パスワードをお忘れの方</div>
                <div class="card-body">
                    <p>
                        ご登録のメールアドレスを入力してください。
                        確認コードを記載したメールをお送りします。
                    </p>

                    <form method="POST" action="{{ route('password.forgot.send') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="email" class="form-label">メールアドレス</label>
                            <input id="email" type="email" name="email" value="{{ old('email') }}"
                                   class="form-control" autofocus>
                            <div class="invalid-feedback" data-item="email">{{ $errors->first('email') }}</div>
                        </div>

                        <button type="submit" class="btn btn-primary">確認コードを送信する</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
