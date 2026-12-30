<!DOCTYPE html>
<html lang="ja">
<head>
    @include('_common_head')
    {{-- 顔写真のアップロード欄があるので、CSRFトークンの<meta>とajax_upload.jsを読み込む。
         経歴の行を足す・消すのに、repeatable_group.jsも読み込む。 --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script type="module" src="{{ asset_ts('vendor/pkg/js/ajax_upload.js') }}"></script>
    <script type="module" src="{{ asset_ts('vendor/pkg/js/repeatable_group.js') }}"></script>
</head>
<body class="bg-light">
@include('_common_header')

<div class="container" style="max-width: 1000px;">
    @include('neobit::_breadcrumbs')
    @include('_common_messages')

    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">プロフィール編集</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('mypage.update') }}">
                        @csrf
                        {{-- HTMLフォームはGET/POSTしか送れないため、実際にはPOSTで送りつつ
                             このhiddenフィールド(_method)でPATCHとして扱ってほしいことを伝える。
                             Laravelがこれを見て、routes/web.phpのRoute::patch(...)へ振り分ける。 --}}
                        @method('PATCH')
                        {{-- ほかの画面での更新を見つけるための値（FormFlow） --}}
                        <input type="hidden" name="__form_hash" value="{{ $input['__form_hash'] }}">

                        <div class="mb-3">
                            <label for="name" class="form-label">お名前 {!! $required['name'] !!}</label>
                            <input id="name" type="text" name="name"
                                   class="form-control"
                                   value="{{ $input['name'] ?? '' }}" autofocus>
                            <div class="invalid-feedback" data-item="name">{{ $errors->first('name') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="kana" class="form-label">フリガナ {!! $required['kana'] !!}</label>
                            <input id="kana" type="text" name="kana"
                                   class="form-control"
                                   value="{{ $input['kana'] ?? '' }}">
                            <div class="invalid-feedback" data-item="kana">{{ $errors->first('kana') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">メールアドレス {!! $required['email'] !!}</label>
                            <input id="email" type="email" name="email"
                                   class="form-control"
                                   value="{{ $input['email'] ?? '' }}">
                            <div class="invalid-feedback" data-item="email">{{ $errors->first('email') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label">電話番号 {!! $required['phone'] !!}</label>
                            <input id="phone" type="text" name="phone"
                                   class="form-control"
                                   value="{{ $input['phone'] ?? '' }}" placeholder="例: 090-1234-5678">
                            <div class="invalid-feedback" data-item="phone">{{ $errors->first('phone') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="birthday" class="form-label">生年月日 {!! $required['birthday'] !!}</label>
                            <input id="birthday" type="date" name="birthday"
                                   class="form-control"
                                   value="{{ $input['birthday'] ?? '' }}">
                            <div class="invalid-feedback" data-item="birthday">{{ $errors->first('birthday') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="prefecture" class="form-label">都道府県 {!! $required['prefecture'] !!}</label>
                            {{-- $input['prefecture']（コントローラー側でold()と$member->prefectureを
                                 マージしたもの）は「バリデーション失敗直後は送信された文字列」
                                 「それ以外は$member->prefectureのint（キャスト済み）」という
                                 2通りの型が混ざるので、比較前に(int)で揃えている。 --}}
                            <select id="prefecture" name="prefecture"
                                    class="form-select">
                                <option value="">選択してください</option>
                                @foreach (code_table('prefectures') as $code => $name)
                                    <option value="{{ $code }}"
                                            @selected((int) ($input['prefecture'] ?? 0) === $code)>
                                        {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback" data-item="prefecture">{{ $errors->first('prefecture') }}</div>
                        </div>

                        {{-- お知らせメールを受け取るかどうか。$input['notice_mail']は、送信された文字列と
                             それ以外のintの2通りがあるので、比べる前に(int)でそろえる。 --}}
                        <div class="mb-3">
                            <div class="form-label d-block">お知らせメール {!! $required['notice_mail'] !!}</div>
                            @foreach (code_table('notice_mail') as $code => $name)
                                <div class="form-check form-check-inline">
                                    <input id="notice_mail_{{ $code }}" type="radio" name="notice_mail" value="{{ $code }}"
                                           class="form-check-input"
                                           @checked((int) ($input['notice_mail'] ?? 1) === $code)>
                                    <label for="notice_mail_{{ $code }}" class="form-check-label">{{ $name }}</label>
                                </div>
                            @endforeach
                            <div class="form-text">サイトからのお知らせを、メールでお届けします。</div>
                            <div class="invalid-feedback" data-item="notice_mail">{{ $errors->first('notice_mail') }}</div>
                        </div>

                        {{-- 顔写真。選んだ時点でアップロードされ、「更新する」で保存される。
                             写真を見られるのは本人とスタッフだけ（履歴書のPDFにも使う）。 --}}
                        <div class="mb-3">
                            <label class="form-label d-block">顔写真</label>
                            @include('neobit::_ajax_upload_block', [
                                'model' => $member,
                                'input' => $input,
                                'field' => 'photo',
                                'readonly' => '',
                                'uploadUrl' => route('mypage.ajaxUpload'),
                            ])
                        </div>

                        {{-- 経歴（学歴・職歴）。最初から10枠を並べ、20枠まで足せる。履歴書のPDFの学歴・職歴の欄に出る --}}
                        <div class="mb-3">
                            <label class="form-label d-block">経歴（学歴・職歴）</label>
                            @include('neobit::_repeatable_group', [
                                'group' => 'careers',
                                'row' => '_member_career_row',
                                'model' => $member,
                                'input' => $input,
                                'readonly' => '',
                                'addLabel' => '経歴を追加',
                            ])
                            <div class="invalid-feedback" data-item="careers_id">{{ $errors->first('careers_id') }}</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">更新する</button>
                            <a href="{{ route('mypage') }}" class="btn btn-outline-secondary">キャンセル</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@include('_common_footer')
</body>
</html>
