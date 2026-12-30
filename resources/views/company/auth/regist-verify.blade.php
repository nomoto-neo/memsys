@section('title', '確認コードの入力')
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('company._common_head')
</head>
<body class="bg-light">
@include('company._common_header')

<div class="container" style="max-width: 1000px;">
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">確認コードの入力</div>
                <div class="card-body">
                    <p>
                        {{ $email }} 宛に確認コードを送信しました。
                        メールに記載された6桁の数字を入力すると、お申し込みが完了します。
                    </p>

                    <form method="POST" action="{{ route('company.regist.verify.confirm') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="code" class="form-label">確認コード</label>
                            <input id="code" type="text" name="code"
                                   class="form-control"
                                   inputmode="numeric" autocomplete="one-time-code" autofocus placeholder="000000">
                            <div class="invalid-feedback" data-item="code">{{ $errors->first('code') }}</div>
                        </div>

                        <button type="submit" class="btn btn-primary">申し込む</button>
                    </form>

                    <form method="POST" action="{{ route('company.regist.verify.resend') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn btn-link p-0">確認コードを再送する</button>
                    </form>

                    {{-- メールアドレスを間違えていた場合など。入力画面に戻り、
                         パスワード以外の入力内容はそのまま引き継ぐ。 --}}
                    <form method="POST" action="{{ route('company.regist.verify.back') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-link p-0">入力内容を修正する</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@include('company._common_footer')
</body>
</html>
