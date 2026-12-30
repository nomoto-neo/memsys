@section('title', 'お問い合わせの完了')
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
            <p>お問合せいただきありがとうございます。<br>1営業日以内に担当者よりご連絡させていただきます。</p>

            <a href="/" class="btn btn-primary mt-3">ホームへ戻る</a>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
