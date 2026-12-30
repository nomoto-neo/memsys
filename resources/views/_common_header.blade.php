{{--
    訪問者と会員の画面のヘッダー。サイトの名前・グローバルナビ・ログインとマイページのボタン。
    ログインしているかはこの中で見分ける。
--}}
<nav class="navbar navbar-expand navbar-light bg-white border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand" href="/">{{ config('neobit.site.name') }}</a>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('news.index') }}" class="nav-link">お知らせ</a>
            {{-- 固定ページ（管理画面の「固定ページ一覧」で書く）へのリンク。URLの名前を決め打ちで
                 書いているので、ページの名前を変えたり、ページを消したりしたら、ここも直す --}}
            <a href="{{ route('pages.show', 'aboutus') }}" class="nav-link">会社概要</a>
            <a href="{{ route('contact.create') }}" class="nav-link">お問い合わせ</a>
            {{-- 会員登録をしなくても、お知らせメールだけを受け取れる（NewsletterController）。
                 会員が申し込んでも、会員の設定が「受け取る」になるだけなので、ログインしていても出す --}}
            <a href="{{ route('newsletter.create') }}" class="nav-link">メルマガ登録</a>
        </div>
        <div class="ms-auto d-flex align-items-center gap-2">
            {{-- @auth / @guest はAuth::check()の結果で表示を切り替えるBladeの専用構文。
                 @auth ... @else ... @endauth という書き方が使える。 --}}
            @auth
                <span class="text-muted small">{{ Auth::user()->name }} さん</span>
                <a href="{{ route('mypage') }}" class="btn btn-sm btn-outline-primary">マイページ</a>
                <form action="{{ route('logout') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">ログアウト</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="btn btn-sm btn-outline-primary">ログイン</a>
                <a href="{{ route('regist.create') }}" class="btn btn-sm btn-primary">会員登録</a>
            @endauth
        </div>
    </div>
</nav>
