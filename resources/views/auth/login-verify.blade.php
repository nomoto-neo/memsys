@section('title', '確認コードの入力')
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

    {{-- 個人会員のログインの2段階目。中身は、どのログインでも同じ_two_factorにある --}}
    <div class="row justify-content-center">
        <div class="col-md-6">
            @include('neobit::_two_factor')
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
