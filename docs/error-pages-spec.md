# 仕様メモ：エラーの画面を日本語の独自の画面にし、Vite の一覧を外から読めなくする（error-pages）

- 実装プロンプト：`docs/prompt/error-pages.md`（git で管理しない）
- 見た目の見本：https://claude.ai/artifact/5Pp5WfvWcGXtLRfJdPWUqo の「案B改3」の下の段
- 実装完了日：2026-11-24
- 2026-12-23 に npm と Vite をやめたので、Vite の一覧（`/build/manifest.json`）を止める決まりは消した（`docs/drop-npm-spec.md`）。エラーの画面の部分は、このメモのとおり

## A. 概要

**目的・解決する課題**

- エラーの画面が Laravel の決まった英語の画面（「404 | Not Found」「419 | Page Expired」）のままだった。`lang/ja.json` で訳していたのは 429 だけ。見た人が何をすれば良いか分からず、見た目から Laravel を使っていると分かった
- メンテナンス中の画面は、Bootstrap のカードを置いただけの見た目だった
- Vite のまとめの一覧（`/build/manifest.json`）を外から読めた。`resources/js/app.js`・`vendor/neobit/core/…` のパスが並び、Laravel とネオビットフレームワークを使っていることが分かった

**やったこと**

- フレームワークに、日本語のエラーの画面（401・403・404・419・429・500・503・4xx・5xx）を持たせた。どの案件でも日本語になり、案件は Laravel の決まりのまま `resources/views/errors/` で上書きできる
- エラーの画面とメンテナンス中の画面を、同じ1枚の形（`neobit::layouts.error`）にした
- `public/.htaccess` で、`/build/manifest.json` を入口に回し、ほかの無い URL と同じ 404 にした

| 範囲 | 変えたもの |
|---|---|
| フレームワーク | `resources/views/layouts/error.blade.php`（新規）・`resources/views/maintenance.blade.php`・`resources/error_views/errors/` の9つ（新規）・`src/NeobitServiceProvider.php`、利用ガイド（guide.md・blade.md・names.md・settings.md・access-restriction.md・public-files.md） |
| memsys | `public/.htaccess`・`tests/Feature/ErrorPagesTest.php`（新規）・`check_latest.sh`・`docs/security-external-check.md`・`docs/project-overview.md` |

## B. 実装仕様

**画面の文**

| 番号 | 見出し | 小さい文 |
|---|---|---|
| 401 | ログインが必要です | |
| 403 | このページは表示できません | |
| 404 | ページが見つかりません | |
| 419 | 有効期限が切れました | 前の画面に戻り、再読み込みしてから再度お試しください。 |
| 429 | 時間を置いて再度お試しください | |
| 500 | エラーが発生しました | |
| 503 | ただいまメンテナンス中です（メンテナンス中の画面） | しばらくお待ちください。 |
| 4xx | このページは表示できません | |
| 5xx | エラーが発生しました | |

- `4xx`・`5xx` は、番号の画面が無いエラー（405・413・502 など）のときに Laravel が探す画面。番号は `$exception->getStatusCode()` で、起きたエラーの番号を出す
- 503 は `@include('neobit::maintenance')`。`php artisan down` とアクセス制限で同じ画面になる

**共通の形**（`neobit::layouts.error`）

- セクション `code`（番号）・`heading`（見出し）・`message`（小さい文。無くてよい）を受け取る
- 白い背景の真ん中に縦に並べる。番号は 2rem・太字・`#b4b9c1`、見出しは 1.25rem・ふつうの太さ、小さい文は .85rem・`#5b6474`
- 一番下に「© サイト名」。`<title>` は「見出し - サイト名」。サイト名（`config('neobit.site.name')`）が空なら、どちらにもサイト名を出さない
- `<meta name="robots" content="noindex">`
- サイトのレイアウトを継承しない。DB・セッション・ログイン中の人の情報を使わない。CSS は画面の中に書き、外の CDN は読まない
- 案件は `resources/views/vendor/neobit/layouts/error.blade.php` で全部の見た目を変えられる

**探す順**（`NeobitServiceProvider::register()`）

- `packages/neobit/core/resources/error_views` を、設定の `view.paths` の最後に足す。Laravel は `view.paths` の各場所の `errors/` を順に探し、最後に自分の画面を探すので、案件 → フレームワーク → Laravel の順になる
- もう入っていれば足さない（設定をキャッシュしているとき）
- パスは `dirname(__DIR__)` で作り、`..` を入れない

**`/build/manifest.json`**

- `public/.htaccess` の `# Send Requests To Front Controller...` の前に、`RewriteRule ^build/manifest\.json$ index.php [L]`
- `PublicFiles` は `build` の下を返さないので、どのルートにも当たらず、ほかの無い URL と同じ 404 の画面になる

## C. 前提・依存

- Laravel の `RegisterErrorViewPaths`（例外のハンドラーが描くときに、`view.paths` から `errors::` の名前空間を作る）と、番号の画面が無いときに `errors::4xx`・`errors::5xx` を探す決まり
- `errors::` の名前空間は、例外のハンドラーが描くときにしか無い。アクセス制限（`RestrictSiteAccess`）が直接描くメンテナンス中の画面からも使えるよう、共通の形は `neobit::` に置いた
- 入口の見張りが IP ブロックで返す 404（`storage/app/gatekeeper/404.html`）は、例外のハンドラーに描かせて作る。`neobit:gatekeeper --export` で新しい 404 になる

## D. 設計判断とトレードオフ

| 判断 | 選んだもの | 選ばなかったもの |
|---|---|---|
| 日本語にする手段 | 独自の画面 | `lang/ja.json` に訳を足す：文は日本語になるが、見た目は Laravel の画面のまま |
| 画面の持ち主 | フレームワーク | memsys だけに置く：案件ごとに作ることになる |
| 置き場所 | `view.paths` に足す、中が `errors/` だけの場所 | フレームワークの `resources/views` を `view.paths` に足す：名前空間なしで探す画面の名前とぶつかる |
| 共通の形の置き場所 | `neobit::layouts.error` | `errors::_layout`：アクセス制限が直接描くメンテナンス中の画面からは、`errors::` を使えない |
| CSS | 画面の中に書く | Bootstrap の CDN：外のサーバーが落ちると崩れ、使っている部品の手がかりにもなる。フレームワークの決まり（Bootstrap を CDN で読む）からは外れるが、エラーの画面だけの例外 |
| 出す内容 | 番号・見出し。419 とメンテナンスだけ小さい文 | 全部に説明の文：蛇足。トップへのリンク：見本で見比べて外した |
| 419 の見出し | 「有効期限が切れました」と、することの小さい文 | することだけを見出しにする：この見た目では、何が起きたかを見出しにするほうが分かりやすい |
| `manifest.json` の止め方 | 入口に回して、ほかの無い URL と同じ 404 | Apache の 403・404：見た目が違い、「何かある」と分かる |

## E. 課題・懸念点

| 重さ | 中身 |
|---|---|
| 中 | `public/.htaccess` の行は、Apache の動きなので PHPUnit では確かめられない。テストは、入口に回った後の Laravel の 404 だけを確かめている。サーバーで外から確かめる（`security-external-check.md` の手順5） |
| 低 | `XSRF-TOKEN` の Cookie は、Laravel を使っている手がかりのまま残っている。JavaScript からの送信で使っているかを確かめてから決める。`/up` は、フレームワークの死活監視（テキストの `up` を返す。`FrameworkRoutes::health()`）にしたので、Laravel の画面は出ない |
| 低 | 日本語のフォントは太さの段が少ないものがある。ヒラギノは見出しのふつうの太さ（400）がそのまま出るが、ほかの太さを指定すると寄って見える |

## F. セキュリティ・権限・データ整合性の注意

- エラーの画面は DB・セッションを使わないので、DB が落ちたときも出せる。500 の画面が別のエラーを起こさない
- 画面に出すのはサイト名と決まった文だけで、エラーの中身（例外の文・パス）は出さない。`APP_DEBUG=true` のときの Laravel のデバッグの画面は、番号の画面の無い例外（`HttpException` 以外）で今までどおり出る。サーバーは `APP_DEBUG=false`
- `noindex` を付け、検索エンジンにエラーの画面を載せない

## G. テスト状況

- `tests/Feature/ErrorPagesTest.php`（8件）
    - 無い URL：日本語の 404 が出て、`Not Found` が出ない
    - `abort()` の 401・403・419・429・500：見出しと番号が出る。419 は小さい文も出る
    - 503：メンテナンス中の画面の文が出る
    - 405・413・502：`4xx`・`5xx` の画面が、起きたエラーの番号を出す
    - アプリの `resources/views/errors/404.blade.php` があれば、そちらが先（試す間だけ置いて消す）
    - `/build/manifest.json`：ほかの無い URL と同じ 404
    - `view.paths` にフレームワークの場所が1回だけ入り、`..` を含まない
    - サイト名があれば `<title>` と「© サイト名」に出て、空なら出ない
- アクセス制限・入口の見張りのテスト（メンテナンス中の画面の文）は、直さずに通った
- `php artisan view:cache` で、新しい画面もコンパイルできた
- `check_latest.sh` を手元で流し、NG が無い
- 全体：593件のうち592件が通り、1件は飛ばした（前からのもの）。Pint を流した

## H. 今後の改善提案・TODO

- `XSRF-TOKEN` の Cookie を、外から分からない形にできるかを確かめる
- 案件のレイアウトに合わせたエラーの画面が欲しくなったら、共通の形（`layouts.error`）を上書きする例を利用ガイドに足す
