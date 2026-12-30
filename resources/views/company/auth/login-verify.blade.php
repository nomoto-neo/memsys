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

    {{-- 企業会員のログインの2段階目。中身は、どのログインでも同じ_two_factorにある --}}
    <div class="row justify-content-center">
        <div class="col-md-6">
            @include('neobit::_two_factor')
        </div>
    </div>
</div>

@include('company._common_footer')
</body>
</html>
