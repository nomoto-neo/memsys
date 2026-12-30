{{-- 企業会員の画面のヘッダー。個人会員の画面（白）・管理画面（黒）と見分けられるよう、色を変えている --}}
<nav class="navbar navbar-expand navbar-dark bg-primary mb-4">
    <div class="container">
        <a class="navbar-brand" href="{{ route('company.mypage') }}">{{ config('neobit.site.name') }} 企業会員</a>
        <div class="ms-auto d-flex align-items-center gap-2">
            {{-- ログイン中の担当者は、企業会員のガードから取る --}}
            @auth('company')
                <span class="text-light small">
                    {{ Auth::guard('company')->user()->company->name }}
                    {{ Auth::guard('company')->user()->name }} さん
                </span>
                <a href="{{ route('company.mypage') }}" class="btn btn-sm btn-outline-light">マイページ</a>
                <form action="{{ route('company.logout') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-light">ログアウト</button>
                </form>
            @else
                <a href="{{ route('company.login') }}" class="btn btn-sm btn-outline-light">ログイン</a>
                <a href="{{ route('company.regist.create') }}" class="btn btn-sm btn-light">企業会員登録</a>
            @endauth
        </div>
    </div>
</nav>
