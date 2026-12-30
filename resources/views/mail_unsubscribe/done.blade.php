{{--
    お知らせメールの配信停止の完了。そのアドレスの会員がいてもいなくても、同じ表示にする。
--}}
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

    <div class="card">
        <div class="card-header">お知らせメールの配信停止</div>
        <div class="card-body text-center py-5">
            <p>お知らせメールの配信を停止しました。</p>
            <p class="text-muted small">会員の方は、マイページのプロフィール編集から、いつでも再開できます。</p>

            <a href="/" class="btn btn-primary mt-3">ホームへ戻る</a>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
