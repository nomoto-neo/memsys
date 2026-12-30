[利用ガイド](../guide.md) ＞ 画面（Blade）の決まり

# 画面（Blade）の決まり

## 画面の書き方

- **画面の組み立て方**は、訪問者の側と管理画面で違います。
    - 訪問者の側（訪問者・会員・企業会員）は、`<!DOCTYPE html>` から `</html>` までを1つのファイルに書き、共通の部分を `@include('_common_head')` などで取り込みます。書き方は下の「訪問者の側の画面」にあります。
    - 管理画面は、`@extends('layouts.admin')` でレイアウトを継承し、本文を `@section('content')` に書きます。操作ログなどのフレームワークの画面も、同じレイアウトを継承します。
- **処理結果のメッセージ**：コントローラーが `->with('status', '...')`（緑）・`->with('error', '...')`（赤）で渡すと、訪問者の側では `_common_messages` が、管理画面ではレイアウトが表示します。
- **画面ごとの CSS・スクリプト**：その画面だけで使うもの（アップロード、WYSIWYG、並び替えなど）の書き場所です。全画面で使うものは、フレームワークの `global.js` と `global.css` にあり、`_common_head` と管理画面のレイアウトが読み込んでいます。

    | 差し込む場所 | 訪問者の側 | 管理画面 |
    |---|---|---|
    | `<head>` の中 | `@include('_common_head')` の後に直接書く | `@push('head-extra')` |
    | `<body>` の終わり | `@include('_common_footer')` の後、`</body>` の前に直接書く | `@push('scripts')` |

- **全体で使う CSS**：フレームワークの `global.css` にあります。どの画面も読み込んでいます。画面の CSS は Bootstrap を使い、このファイルには、Bootstrap で足りない分だけを書いています。今あるのは、見本の文字の濃さ、エラー欄の表示、読み取り専用の表示、WYSIWYG の本文の表示、削除済みの行の色です。その画面だけで使う CSS は、上の表の `<head>` の中に書きます。
- **サイトの CSS・JS（デザイナーが置くもの）**：ビルドせずに使います。デザイナーはビルドの環境を持っていないことが多く、CSS を直すたびにエンジニアがビルドするのは現実的でないためです。
    - 公開ディレクトリ（`public/`）の下に置きます。置き場所はデザイナーの流儀で決めてかまいません。下の例の `css/site.css`・`js/site.js` は参考です。`public/vendor/` の下には置きません。フレームワークの JS・CSS の置き場所で、`neobit:publish` が写すときに消えるためです。
    - `_common_head`（企業会員は `company/_common_head`、管理画面はレイアウト）で、`global.css` の後に読み込みます。**`/css/site.css` と直に書かず、`asset_ts()` で読み込みます**。ファイルの更新日時を `?ts=` で付けるので、差し替えた後にブラウザが古いファイルを使い続けません。

    ```blade
    {{-- フレームワークの全体の CSS・JS --}}
    <link href="{{ asset_ts('vendor/pkg/css/global.css') }}" rel="stylesheet">
    <script type="module" src="{{ asset_ts('vendor/pkg/js/global.js') }}"></script>
    {{-- サイトの CSS・JS（デザイナーが公開ディレクトリに置く。置き場所は例）。
         差し替えた後に古いファイルが使われないよう、更新日時（?ts=）を付けて読み込む。/css/site.css と直に書かない --}}
    <link href="{{ asset_ts('css/site.css') }}" rel="stylesheet">
    <script src="{{ asset_ts('js/site.js') }}" defer></script>
    ```

    - 出力は `https://example.com/css/site.css?ts=1766480000` のようになります。
    - ファイルは UTF-8 で保存します。`public/.htaccess` が、`.css`・`.js` を UTF-8 として返します。
    - 公開ディレクトリは改ざん監視の対象です。送るときは、Blade と同じく鍵のファイルも一緒に送ります（[deploy.md](deploy.md) の「デザイナーの手順」）。
- **入力欄の見本の文字（placeholder）**：濃さは、`global.css` で全体を `opacity: 0.5` にそろえています。入力した値と見分けやすくするためです。確認コード（6桁）の入力欄には、`placeholder="000000"` を付けます。バックアップコードの入力欄は `0000-0000` です。
- **フォームの補助（global.js）**：必須マーク（`.required-mark`）の付いたラベルの `for` の欄に `required` 属性を付ける、エラー欄（`.invalid-feedback[data-item]`）に文言があれば同じ名前の欄を赤くする、ブラウザの入力チェックの結果を同じエラー欄に出す、入力し直したらエラー表示を消す、エラーのあるモーダルを開く、クラス名 `ajax_submit` の付いたフォームを画面を読み直さずに送る、フォームを送っている間は二重の送信を止めて処理中の表示を出す。画面ごとの設定は要りません。ラベルの `for` と入力欄の `id` を必ず対応させてください。
- **フォームの送信中の表示（global.js）**：どのフォームも、送信した瞬間から2回目の送信を止めます。0.3秒経っても画面が切り替わらなければ、画面全体を覆って処理中であることを見せます。目印は要りません。確認コードのメールが2通届く、登録が2件できる、といったことを防ぐためです。すぐ切り替わる画面では、表示は出ません。リンクでの移動には出しません。読み込みを Esc キーで止めたときと、ブラウザの「戻る」で画面が復元されたときは、送信できる状態に戻ります。
- **ファイルを返すものは、フォームにせずリンクにします（global.js）**。フォームにするときは `target` を付けます。ファイルが返ってくると画面が切り替わらないので、処理中の表示が覆ったままになるためです。`target` の付いたフォームには、送信中の表示の仕組みは働きません。CSV のダウンロードと PDF は、どれもリンクにしてあります。
- **モーダルの中のフォーム（global.js）**：入力欄のあるフォームには `<form class="ajax_submit" ...>` と書きます。`global.js` が画面を読み直さずに送り、エラーは同じフォームのエラー欄（`.invalid-feedback[data-item]`）に出します。うまくいったときだけ、コントローラーが返した移動先へ移ります。送っている間は、画面全体を覆って処理中であることを見せます。エラーのたびに画面を読み直すと、モーダルが閉じて開き直すことになるためです。
    - コントローラーは、ふつうの送信と同じくリダイレクトを返します。JSON への読み替えは、ミドルウェア `AjaxFormResponse` が行います。エラーは `redirect()->withErrors([...])` でも `validate()` でもかまいません。
    - 削除の確認のように入力欄の無いモーダルには、付けなくてかまいません。エラーが出ないためです。
    - JavaScript が動かなかったときは、ふつうの送信になります。そのときは、エラーのあるモーダルを `global.js` が自動で開きます。
    - モーダルを使う画面には、Bootstrap の JavaScript が要ります。管理画面のレイアウトは読み込んでいますが、`_common_head` は読み込んでいないので、訪問者の側ではその画面の `<head>` に書いて読み込みます（例：`mypage/two-factor.blade.php`）。
- **クラス名と `data-` の使い分け**：JavaScript に「この要素はこの機能で動かす」と伝えるのは、クラス名です（`ajax_upload_block`・`wysiwyg`・`ajax_submit`）。その機能に値を渡すときに、`data-` の属性を使います（`data-upload-url`・`data-item`・`data-confirm`）。
- **読み取り専用の表示**：管理画面の確認・詳細画面は、入力画面と同じ `_fields` を共有して表示します。`$readonly = ' readonly'`・`$disabled = ' disabled'` を入力欄に展開して、入力できない表示にします。項目が増減したときに、それぞれの画面を書き直さずに済みます。見た目は、全体で使う CSS（フレームワークの `global.css`）で整えています。訪問者向けや企業会員の画面でも、同じ仕組みをそのまま使えます。
- **一覧**：削除済みの行は `row-deleted`、ページ送りは `neobit::_pagination`（件数とページ番号を日本語で出す。[list.md](list.md)）。
- ページ送りで、今のページの左右に展開するページの数は、3つずつです。左右4つずつに増やしたいときは、`onEachSide()` を付けます。

    ```blade
    {{ $records->onEachSide(4)->links('neobit::_pagination') }}
    ```
- **戻り先**：一覧へ戻るリンクは `route('admin.xxx.index', ['back'])`。
- **共通の部分ビュー**（`_confirm_hidden`・`_ajax_upload_block` など）は、フレームワークの `vendor/neobit/core/resources/views/` に置き、モデル名やコントローラー名を書きません。コーナー専用のテンプレート（`admin/news/_fields` など）は、アプリの `resources/views/` に置き、そのコーナーのモデルの定数を参照してかまいません。フレームワークの画面は、`neobit::` を付けた名前で `@include` します（例：`@include('neobit::_confirm_hidden')`）。見た目や文言を変えたいときは、アプリの `resources/views/vendor/neobit/` に同じ名前（例：`_confirm_hidden.blade.php`）で置くと、そちらが使われます。
- **フレームワークの画面が継承するレイアウト**は、`config/neobit.php` の `layouts` の `admin` で、アプリのレイアウトに差し替えます。フレームワークが持つ画面は、どれも管理画面です。既定は、Bootstrap だけの `neobit::layouts.plain` です。レイアウトには、セクション `title`・`content`（必須）・`content-width` と、スタック `head-extra`・`scripts` を用意します。
- **エラーの画面**：404・419 などのエラーは、フレームワークの日本語の画面を出します（`vendor/neobit/core/resources/error_views/errors/`）。Laravel の英語の画面（「404 | Not Found」など）は出しません。
    - 白い背景の真ん中に、番号と見出しの1行を出します。419（フォームの有効期限切れ）だけは、「前の画面に戻り、再読み込みしてから再度お試しください。」を小さく添えます。一番下に「© サイト名」（`SITE_NAME`）を出します。
    - 画面のある番号は、401・403・404・419・429・500・503 です。ほかの番号（405・413 など）は、`4xx`・`5xx` の画面が、起きたエラーの番号を出します。503 は、メンテナンス中の画面（`neobit::maintenance`）と同じです。
    - DB が落ちたときにも出せるよう、サイトのレイアウトは継承しません。DB・セッションを使わず、CSS も画面の中に書き、外の CDN は読みません。
    - 番号ごとに変えるときは、アプリの `resources/views/errors/404.blade.php` のように、番号の名前で置きます（Laravel の決まり）。アプリの画面が先に使われます。
    - 全部の見た目をまとめて変えるときは、共通の形を `resources/views/vendor/neobit/layouts/error.blade.php` に置いて上書きします。セクション `code`（番号）・`heading`（見出し）・`message`（小さい文。無くてよい）を受け取ります。メンテナンス中の画面も、この形を使います。
    - IP ブロックで止めている IP アドレスに返す 404 は、入口の見張りが前もって作った画面です。404 の画面を変えたら、`php artisan neobit:gatekeeper --export` で作り直します（[ip-block.md](ip-block.md)）。
- **旧フレームワークのテンプレート**：Smarty のテンプレート（`.tpl`）は、`tpl2blade.php` で Blade に書き換えられます（[tools.md](tools.md)）。

## 訪問者の側の画面

**ファイル**：`resources/views/_common_head.blade.php`・`_common_header.blade.php`・`_common_messages.blade.php`・`_common_footer.blade.php`、企業会員は `resources/views/company/_common_head.blade.php`・`_common_header.blade.php`・`_common_footer.blade.php`　**実例**：お問い合わせ（`contact/create.blade.php`）・ログイン（`auth/login.blade.php`）

デザイナーが作る HTML は、1ページが丸ごと1ファイルになっています。その形のまま Blade にできるよう、画面は `<!DOCTYPE html>` から `</html>` までを1つのファイルに書き、共通の部分だけを部品として取り込みます。`<body>` のクラスや `data-` の属性も、レイアウトへ渡さずにそのまま書けます。

```blade
@section('title', 'お問い合わせ')
<!DOCTYPE html>
<html lang="ja">
<head>
    @include('_common_head')
    {{-- 添付ファイルのアップロード --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script type="module" src="{{ asset_ts('vendor/pkg/js/ajax_upload.js') }}"></script>
</head>
<body class="bg-light">
@include('_common_header')

<div class="container" style="max-width: 1000px;">
    @include('neobit::_breadcrumbs')
    @include('_common_messages')

    <div class="card">
        …
    </div>
</div>

@include('_common_footer')
</body>
</html>
```

| 部品 | 中身 |
|---|---|
| `_common_head` | 文字コード・viewport・SEO のタグ（`neobit::_seo_head`）・Bootstrap・フレームワークの `global.css` と `global.js` |
| `_common_header` | サイトの名前・グローバルナビ・ログインとマイページのボタン |
| `_common_messages` | 処理結果のメッセージと、パスキーの登録の案内。企業会員の画面も同じものを使う |
| `_common_footer` | フッター |
| `company/_common_head`・`_common_header`・`_common_footer` | 企業会員の画面の分。`@include('company._common_head')` のように書く |

- **画面の名前は、1行目に `@section('title', '…')` で書きます**。`<title>` を直に書くと、管理画面の「SEO設定」と OGP に反映されません（[seo.md](seo.md)）。
- **企業会員の画面には、`neobit::_breadcrumbs` を置きません**。検索に出さない画面のためです。
- **`@push`・`@stack` は使いません**。`<head>` を出した後に本文が動くので、本文や部品の中で `@push('head-extra')` と書いても、エラーも出ずに消えます。
- **開くタグと閉じるタグを、別々の部品に分けません**。本文を囲む `<div class="container">` は、各画面に書きます。片方の部品だけを直して、組が崩れるのを防ぐためです。
- **部品に値を渡しません**。ログインしているか、今どの画面かは、部品の中で見分けます。
- 部品の入れ忘れと使えない書き方は、テスト（`CommonPartsTest`）が見つけます。`resources/views/` から画面を集めるので、足した画面も対象になります。

### デザイナーの HTML を Blade にする手順

1. `<head>` の共通の行を `@include('_common_head')` に、ナビとフッターを `@include('_common_header')`・`@include('_common_footer')` に置き換えます。最初の1ページでは、もらった HTML のナビとフッターを部品のほうへ写します。
2. CSS・JS のパスを `asset_ts()` に、画像のパスを `asset()` に替えます。
3. `<title>` を消し、1行目に `@section('title', '…')` を書きます。
4. 本文の上に `@include('neobit::_breadcrumbs')` と `@include('_common_messages')` を置き、データを出す所とフォームを書きます。

`<body>` の属性は、もらった HTML のまま残します。

```blade
<body id="about" class="page-about two-col" data-page="7" onload="init()">
```

## 管理画面のデザインを案件で変えるとき

管理画面は、案件が書いた画面と、フレームワークが持つ画面（操作ログ・IPブロック管理など）が並びます。両方の見た目がそろうよう、下の表の上から順に、済むところまでで変えます。

| 依頼 | 変えるもの |
|---|---|
| 色やロゴ | 案件の CSS で、`admin.css` の色の変数を上書きする（[settings.md](settings.md) の「管理画面の見た目」）。ロゴは `layouts/admin.blade.php` |
| ヘッダー・メニュー・全体の配置 | `layouts/admin.blade.php` と `admin/_menu.blade.php`、案件の CSS |
| ボタン・表・入力欄の見た目 | 案件の CSS で、Bootstrap のクラスを上書きする |
| 一覧や入力画面の組み方 | 案件の各画面 |

- 案件の CSS は、`layouts/admin.blade.php` で `admin.css` の後に読み込みます。
- **表の3行目までは、フレームワークの画面にもそのまま当たります**。どれも `layouts/admin.blade.php` を継承し、本文はほとんど Bootstrap のクラスで書いてあるためです。操作ログのグラフのように、画面の中に CSS を持つ所が少しあります。
- **フレームワークの画面の組み方まで変えるのは、最後の手段です**。`resources/views/vendor/neobit/admin/` の下に同じ名前（例：`operation_logs/index.blade.php`）で置くと、そちらが使われますが、その画面にはフレームワークの更新が届かなくなります。

### デザイナーへの頼み方

次の文をそのまま渡せます。

> - Bootstrap 5 を土台にして、見た目は CSS の上書きで作ってください
> - 見本は、ログイン・一覧・入力・詳細の4種類をお願いします
> - 見本の中に、ボタン・表・入力欄・入力エラーの表示・確認の小さな画面（モーダル）を入れてください
> - メニューの開閉に今の動きを使うときは、`nb-`・`offcanvas` で始まるクラス名、`data-nb-`・`data-bs-` で始まる属性、`id="adminMenu"` を残してください

## 画面で使えるヘルパー

フレームワークが用意している関数です。どの画面からも呼べます。

| ヘルパー | 使いどころ | 詳細 |
|---|---|---|
| `code_label('prefectures', $value)` | 区分表の値の名前を出す | [code-table.md](code-table.md) |
| `code_options('prefectures', $selected)` | プルダウンの `<option>` を並べる | 同上 |
| `code_table('prefectures')` | 選択肢の一覧（値 => 名前）。チェックボックス・ラジオを `@foreach` で並べる | 同上 |
| `is_match($value, $key)` | 入力値（`$value`）が、選択肢の値（`$key`）に当たっているか。入力値が配列なら、その中にあるか。`@checked()`・`@selected()` に渡す | 同上 |
| `safe_html($html)` | エディタで入力した HTML を、許したタグと属性だけにする。`{!! !!}` で出す HTML は必ず通す | [upload.md](upload.md) |
| `upload_preview_url($model, $input, $field)` | アップロードの欄に出すファイルの URL | 同上 |
| `asset_ts('css/site.css')` | 公開ディレクトリに置いた CSS・JS の URL。更新日時（`?ts=`）を付ける | 上の「サイトの CSS・JS」、下の「フレームワークの JS・CSS」 |
| `seo('title')` | 今のページの SEO の値 | [seo.md](seo.md) |
| `required_mark()` | 必須マーク。管理画面か訪問者向けかで、設定の `form.required_mark` の別の文字を出す | [form.md](form.md) |

- 必須マークは、ふつうはコントローラーが項目ごとの配列を作って `$required` で渡し、画面は `{!! $required['name'] ?? '' !!}` で出します。配列は、`FormFlow` を使うコントローラーなら `requiredFields()`、使わないコントローラーなら `required_fields($this->rules())` で作ります。`required_mark()` を画面に直接書くのは、`rules()` と結び付けない画面だけです。
- `code_keys()` は検証のルールに、`upload_field()`・`upload_input_value()` はアップロードの部分ビューの中で使うもので、画面にはふつう書きません。名前と引数の全部は [names.md](names.md) の「ヘルパー」にあります。

## フレームワークの JS・CSS

フレームワークの JS・CSS は、ビルドせずに公開ディレクトリから読み込みます。npm と Vite は使いません。レガシーなシステムから移るときに手順を増やさないためと、頼るパッケージを減らし、気にする脆弱性とアップデートを少なくするためです。

- **置き場所は `public/vendor/pkg/` です**。`php artisan neobit:publish` が、`vendor/neobit/core/resources/js`・`css` から写します。URL にフレームワークの名前を出さないため、名前は `pkg` にしています。
- **フレームワークを更新したときは、`composer update` が続けて `neobit:publish` を流します**。手で流すことはありません。写したものは、ほかのファイルと同じくサーバーへ送ります。サーバーでは何も作りません。
- **読み込みは `asset_ts()` で書きます**。スクリプトは `type="module"` を付けます。ファイルごとに変数が分かれ、画面を読み終えてから動くようにするためです。

    ```blade
    <script type="module" src="{{ asset_ts('vendor/pkg/js/passkeys.js') }}"></script>
    ```

- **`public/vendor/pkg/` のファイルには手を入れません**。写すたびに上書きされ、フレームワークから無くなったファイルは消えます。直したいときは、サイトの `public/js/` に写して直し、画面の読み込みをそちらへ向けます（[upload.md](upload.md) の「エディタのスクリプトを変えるとき・選ぶとき」）。
- **写すときに、コメントを落とします**。公開ディレクトリのファイルはブラウザから見え、コメントにはフレームワークのクラス名や作りの説明があるためです。元のファイル（`vendor/neobit/core/resources/js`・`css`）のコメントは、そのまま残ります。
    - CSS は `/* */` を全部落とします。
    - JS は、行の頭からのコメント（`//` の行と、`/*` で始まり `*/` で終わる行まで）だけを落とします。**フレームワークの JS のコメントは、行を分けて書きます**。コードの後ろに書いたコメント（`foo(); // …`）は落とせないので、テスト（`PublishedAssetsTest`）が知らせます。
    - ブラウザのエラーに出る行番号は、元のファイルの行番号とずれます。
- **スクリプトどうしは `import` しません**。ほかのスクリプトに渡す部品は、`global.js` が `window` に置きます（アップロードの送信の `window.postUploadFile()`）。`import` で読み込まれる側のファイルには `?ts=` が付かず、差し替えが効かないことがあるためです。

画面で使う部品は、Bootstrap と同じく CDN から SRI（`integrity`）付きで読み込みます。読み込む画面は、フレームワークのスクリプトより前に書きます。

| 部品 | 版 | 使うスクリプト | 読み込む画面 |
|---|---|---|---|
| SortableJS | 1.15.7 | `code_editor.js`、カテゴリーの一覧 | 並べ替えのある画面 |
| SunEditor | 3.3.3 | `wysiwyg_suneditor.js`・`wysiwyg_suneditor_content.css` | SunEditor の入力の画面と、本文を表示する画面 |
| @simplewebauthn/browser | 13.3.0 | `passkeys.js` | パスキーのログインと一覧の画面 |

- 版を上げるときは、URL の版と `integrity` の値を一緒に書き換えます。`integrity` は、新しい版のファイルの SHA-384 を Base64 にしたものです。
- SunEditor は、全部の機能が入った版（約800KB）を読み込みます。使う機能は `wysiwyg_suneditor.js` の `PLUGINS` で選びます。
- 版と脆弱性の確かめ方は、プロジェクトの `docs/laravel-dependency.md` にあります。

## サーバーでの作り直し（neobit:rebuild）

サーバーでは、Blade を直したら `php artisan view:cache` が要ります。apache はコンパイル済みの画面を作れないためです。

`php artisan neobit:rebuild` は、前に作り直したときから Blade が変わっていれば、`view:cache` と同じように作り直します。作り終えてから入れ替えるので、作っている間も前の画面が出ます。`view:cache` を毎分流さないのは、変わっていなくても全部を消してから作り直すので、作り直している間に開いた画面がエラーになるためです。

- 初めて流したときは、作り直さずに、今のファイルのしるしを記録するだけです。最初の1回は、`view:cache` を流すか、`--force` を付けて流します。
- `--force` を付けると、元のファイルが変わっていなくても作り直します。
- コードを更新する利用者（devapp など）で流します。作ったファイルの持ち主になるためです。

cron で毎分動かしておけば、Blade を送るデザイナーは、シェルを使わずに済みます。公開ディレクトリの CSS・JS は、作り直しを待たずに効きます。設定と動きは [deploy.md](deploy.md) の「画面の作り直し」にあります。

---

[利用ガイドへ戻る](../guide.md)
