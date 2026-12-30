@section('title', 'メルマガの登録が完了しました')
{{-- 会員のアドレスだったかどうかに関係なく、同じ文を出す（NewsletterController::done()） --}}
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
        <div class="card-body text-center py-5">
            <p class="fw-bold">メルマガの登録が完了しました</p>
            <p>お知らせメールを、ご登録のメールアドレスにお送りします。<br>
                配信を停止したいときは、お知らせメールの末尾にあるURLから停止できます。</p>

            <a href="/" class="btn btn-primary mt-3">ホームへ戻る</a>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
