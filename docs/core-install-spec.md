# 仕様メモ：案件への組み込みを短く・間違えにくくする（core-install）

- 実装プロンプト：`docs/prompt/core-install.md`（git で管理しない）
- 元にした一覧：`docs/core-trial-spec.md` の「`v1.0.0` の前に要るもの」8件
- 実装した日：2026-12-27

## A. 概要

まっさらな Laravel に `neobit/core` を入れたときに見つかった8件を直した。案件が書く `bootstrap/app.php` と `AppServiceProvider` は、サイトで決めるものだけになった。DB の変更は無い。memsys の画面と動きは変わらない。

| # | 直したこと |
|---|---|
| 1 | 利用ガイドに、導入のページ `install.md` を足した |
| 2 | `laravel/passkeys` の URL を、`NeobitServiceProvider` が止める |
| 3 | 検証のエラーの日本語の文言を、フレームワークが持つ |
| 4 | どの案件でも同じになる組み込みを、フレームワークへ移した |
| 5 | 利用ガイドのファイルの案内135か所を、`vendor/neobit/core/…` にそろえた |
| 6 | パッケージの中の、memsys の仕様メモへの案内14か所を無くした。仕様メモにしか無かった CSV 取り込みの決まり（処理だけのモードなど）は、`csv-import.md` に足した |
| 7 | パッケージの `.gitattributes` で、改行を LF に決めた |
| 8 | `settings.md` の `rebuild` と、`docs/new-project-files.md` の `package.json` を消した |

## B. 実装仕様

### 案件が呼ぶもの（`bootstrap/app.php`）

| 書くもの | 行うこと |
|---|---|
| `FrameworkMiddleware::register($middleware)` | 全体のミドルウェア5つと、`web` のグループの2つを決まった順に足す。`RestrictAdminAccess` を、ログインの確かめのすぐ前に通す |
| `FrameworkMiddleware::loginRedirects($middleware, $routes, default: …)` | 未ログインのときと、ログイン済みでログイン画面を開いたときの移動先を、ルート名の頭で分ける。開こうとした画面を覚える（`LoginRedirect::remember()`） |
| `FrameworkRoutes::admin($file)` | 管理画面のルートのファイルを読む。頭の URL・`admin.`・`web`・`RestrictAdminAccess`・`NoIndexHeader` を付ける |

### フレームワークが自動で行うもの（`NeobitServiceProvider`）

- `register()`：パスキーのパッケージのルートを止め、モデルを差し替える
- `boot()`：日本語の文言、ログイン・ログアウトの操作ログ、信頼するプロキシ、回数の制限 `admin-screen`、照合 `eloquent-legacy`、モデルの短い名前 `redirect`

案件の `AppServiceProvider` より先に動く。`admin-screen` のように名前の付いたものは、案件が同じ名前で書けば案件のものになる。

### 日本語の文言

優先の順は、案件の `lang/ja/` → フレームワークの `resources/lang/` → Laravel。Laravel は後から足した場所を優先するので、フレームワークの場所の後に、案件の場所をもう一度足している。案件は、変えるキーだけを書く。memsys に残したのは `custom` の `publish_end_at.after_or_equal` だけ。

## C. 前提と依存

- `laravel/passkeys` のルートの登録は、パッケージの `boot()` にある。それより前の `register()` で止めている。パッケージが登録の時期を変えると効かなくなるので、テストで見張る
- 文言の重ね方は、Laravel の `loadTranslationsFrom()` を名前空間なしで呼んだときの動きに頼っている

## D. 設計判断とトレードオフ

| 決めたこと | 選ばなかった案と理由 |
|---|---|
| ミドルウェアは、案件が1行ずつ呼ぶ | パッケージが自動で足す：呼び忘れは無いが、何が足されたかが案件のコードから見えず、外す手も無い。呼び忘れには、`install.md` の「確かめる」の表で気付ける |
| 短い名前 `admin.ip` を無くし、クラスで付ける | フレームワークが `alias()` で登録する：Laravel の `alias()` は呼ぶたびに前の登録を捨てるので、案件の短い名前と打ち消し合う |
| 文言は案件へ写さず、パッケージから読む | `neobit:publish` で写す：直した文言が、手を入れた案件に届かない |
| `Throwable` を critical にする1行は、案件に残す | フレームワークへ移す：守りではなく、エラーの通知の範囲を決める設定なので、案件ごとに変えられるようにする |

## E. 課題と懸念点

- **日本語の文言の無い検証ルールが14個ある**：`any_of`・`array_keys`・`ascii`・`base64`・`can`・`contains`・`doesnt_contain`・`encoding`・`hex_color`・`in_array_keys`・`list`・`prohibited_if_accepted`・`prohibited_if_declined`・`required_if_declined`。移す前から無かったもので、memsys では使っていない。案件が使うと英語で出る
- **前に書いた仕様メモの記述**：`route-files-spec.md`・`admin-path-spec.md` の `admin.ip` と、`laravel-dependency.md` の `AppServiceProvider`（認証のイベント・回数の制限）は、この変更の前の形のまま
- `install.md` の5章は、案件の雛形ができるまでの形。雛形ができたら、雛形の案内に替える

## F. セキュリティと権限とデータ整合性の注意

- 管理画面のルートのファイルを分けたときは、必ず `FrameworkRoutes::admin()` で読む。`Route::middleware('web')` で読むと、IP アドレスの制限が掛からない
- サーバーにルートのキャッシュ（`bootstrap/cache/routes-v7.php`）があると、古い `admin.ip` の名前が残り、管理画面が 500 になる。送った後に `php artisan route:clear` を実行する。デプロイの手順（`deploy.md`）では、ルートのキャッシュは作っていない
- サーバーに古い `lang/ja.json` が残ると、フレームワークで直した文言より優先される。`check_latest.sh` が知らせる
- ログインの記録を `AppServiceProvider` に残したままにすると、1回のログインが2行になる。`check_latest.sh` が知らせる

## G. テスト状況

| 確かめたこと | 結果 |
|---|---|
| memsys のルート（URL・名前・ミドルウェア）・全体のミドルウェア・優先の順・短い名前・モデルの短い名前を、前後で比べた | 違いは、短い名前 `admin.ip` が無くなったことだけ |
| 検証の文言125件と `ja.json` の1件を、前後で比べた | 同じ |
| 全テスト | 677件のうち675件が合格、2件は前からの対象外 |
| 足したテスト | `FrameworkMiddlewareTest`（順番・優先の順・移動先・管理画面のまとまり・パスキーの URL・ログの件数・プロキシ）、`FrameworkTranslationsTest`（文言の優先の順）、`PackageReferencesTest`（パッケージの中の案内の先） |
| `core_trial` を試しの版 `v1.0.0-beta.3` へ上げ、`install.md` に載せたコードをそのまま置き、`lang/` を消した | ログイン・8画面・保存・権限・入口の見張りの操作が通る。リダイレクトの登録だけは、前の回に登録した同じ URL が残っているので断られる |
| `install.md` の「確かめる」の表 | 表のとおりの応答が返る |
| 設定・ルート・画面のキャッシュ | 3つとも作れる |
| Windows で新しく取得したときの改行 | CRLF のファイルが、beta.1 は281のうち281、beta.3 は290のうち0。先に古い版を入れてあった場所では、更新で変わらなかったファイルは CRLF のまま残る。`v1.0.0` より前に入れた案件は無いので、影響は無い |

確かめていないこと。

- 5章の「見本のサイトから写す」は、前の回に写したファイルのまま流した。まっさらな Laravel から写し直してはいない
- サーバーでの動き。モデルケースの仮 URL で行う

## H. 今後の改善提案

1. 日本語の文言の無い14個のルールに、文言を足す
2. 案件の雛形を作り、`install.md` の5章を雛形の案内に替える
