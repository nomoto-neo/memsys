@section('title', 'バックアップコード')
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

    {{-- バックアップコードを1回だけ見せる画面。中身は、どのログインでも同じ_two_factor_backup_codesにある --}}
    <div class="row justify-content-center">
        <div class="col-md-6">
            @include('neobit::_two_factor_backup_codes', ['nextLabel' => '確認しました。マイページへ進む'])
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
