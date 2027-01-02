# Laravel 標準との違い

Laravel には慣れていて、memsys を初めて触るエンジニア向けの一覧。Laravel 標準の書き方や動きのつもりで触ると戸惑うところを、領域ごとにまとめた。

- 特に引っかかりやすいものには ★ を付けた
- 使い方の詳細は、「詳しくは」の列のファイルにある。`.md` だけのものは、利用ガイドの `vendor/neobit/core/docs/` の下のファイル（memsys では `packages/neobit/core/docs/`）
- コードを書くときの決まりの全体は `vendor/neobit/core/docs/rules.md` にある

## 入口とリクエストの流れ

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ★ `public/index.php` | Composer を読んで Laravel を起動するだけ | その前に入口の見張り（`gatekeeper.php`）が IP ブロックとアクセス制限を判断する。ここで止めた要求は Laravel のログに残らない | `ip-block.md` |
| ★ `public/` の HTML・PHP | Apache がそのまま返す | `.htaccess` で `index.php` に回し、見張りの後に `PublicFiles::serve()` が Laravel を起動せずに返す。`build/manifest.json` は404にする | `public-files.md` |
| URL の末尾の `/` | `.htaccess` で外す | ミドルウェアの `ApplyRedirects` が外す。`public/` に実在するディレクトリの URL では、標準と同じく外さない | `redirect.md` |
| 死活監視の `/up` | `withRouting()` の `health: '/up'`（Blade の画面） | `then:` の中の `FrameworkRoutes::health('/up')`（テキストの `up`）。Laravel の画面は `view:cache` で作られず、apache が画面の置き場所に書けないサーバーではエラーになるため | `structure.md` |
| ★ 全体のミドルウェア | ほぼ空 | `RejectBlockedIp`・`RunScheduleOnRequest`・`SecurityHeaders`・`RestrictSiteAccess`・`ApplyRedirects` を、`FrameworkMiddleware::register()` の1行で足している。404・405 になるアクセスを続けると、開発中でも自分の IP アドレスが自動で止められる | `structure.md`・`ip-block.md` |
| ★ 入力の値 | 送られたまま | `NormalizeInput` が検証の前に全角と半角をそろえる。そろえない項目は、モデルの `RAW_INPUT_FIELDS` に書く | `form.md` |
| CSRF | 全部の POST で確かめる | `mail/unsubscribe` だけは確かめない。メールソフトの「登録解除」からトークンの無い POST が届くため。URL の署名で確かめる | `bootstrap/app.php`・`queue.md` |

## ルート

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ファイル | `web.php` | `web.php`（訪問者と個人会員）・`company.php`（企業会員）・`admin.php`（管理画面）・`pages.php`（固定ページ）。頭の URL・名前・ミドルウェアは `bootstrap/app.php` の `then:` が付ける。管理画面の分は `FrameworkRoutes::admin()` にまとまっている | `structure.md` |
| ★ 当たらない URL | 404 | `pages.php` が最後に全部を受け、固定ページを探す。新しいルートは `pages.php` より前に読むファイルに書く | `structure.md` |
| ★ 管理画面の URL | 決まりは無い | `/app/admin`。設定の `neobit.route.admin_path` で変わるので、URL を直に書かず `route()` を使う。許した IP アドレスのほかには、ログイン画面も含めて404を返す | `settings.md`・`access-restriction.md` |
| フレームワークの画面 | ― | IP ブロック・リダイレクトなどの管理画面は、`admin.php` で `FrameworkRoutes::ipBlocks()` などを1行ずつ呼んで登録する | `structure.md` |

## 設定とデプロイ

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ★ フレームワークのコードの場所 | `vendor/` は触らない | 本体は `packages/neobit/core/`。`vendor/neobit/core` はそこへのリンク（Composer の path リポジトリ）なので、直すのは `packages/` の側 | `docs/packaging-plan.md` |
| 設定ファイル | `config/*.php` | フレームワークの既定の値はパッケージの `config/neobit/` にあり、案件は `config/neobit.php` で上書きする。案件の機能の設定は `site_` で始まるファイル | `settings.md` |
| `.env` | Laravel の項目がひととおり並ぶ | サーバーごとに違う値と秘密の値だけを書く。書いていない Laravel の項目は、控えとして `.env.unused` にある。Laravel はこのファイルを読まない | `settings.md` |
| ★ `bootstrap/cache/` | Web サーバーが書ける | apache は書けない。サーバーでは `config:cache` を人が毎回流す。古いままだと「The bootstrap/cache directory must be present and writable」で止まる | `deploy.md` |
| ★ コンパイル済みの画面 | `storage/framework/views`。開いたときに作る | `bootstrap/cache/views`（`config/view.php`）。`view:cache` か cron の `neobit:rebuild` で作る | `deploy.md`・`docs/compiled-views-spec.md` |
| ★ JS・CSS | npm で部品を入れ、Vite でビルドして `@vite` で読み込む | npm と Vite は使わず、ビルドしない。フレームワークの JS・CSS は `neobit:publish` が `public/vendor/pkg/` へ写し、サイトの CSS・JS と同じく公開ディレクトリから `asset_ts()` で読み込む。画面の部品は CDN から読み込む | `blade.md`・`deploy.md` |
| `composer update` | ― | `neobit:publish` も動く。手を入れた設定の見本やメールのテンプレートに更新があると、新しいものが `〜.pkgnew` で置かれる | `settings.md`・`docs/package-publish-spec.md` |

## コントローラーと入力

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ★ 検証 | Form Request | 使わない。コントローラーの `rules()` に書く。必須マークもここから作る | `rules.md` |
| ★ コントローラーの作り | リソースコントローラーに自由に書く | トレイトの `FormFlow`・`SearchableList` などに乗せ、決まった並び順のブロックで書く。保存する値は `saveValues()` と `$saveFieldNames` で決める | `overview.md`・`form.md` |
| 確認画面 | 無い | 入力・確認・保存の流れが付いている。`$input` には送る項目だけを入れ、確認画面の hidden は `_confirm_hidden` が `$input` から作る | `form.md` |
| ★ 編集のフォーム | ― | hidden の `__form_hash` が要る。書き忘れると、更新が全部断られる | `form.md`・`docs/form-hash-spec.md` |
| 検証のエラーの文言 | 「〇〇は必須です」（項目の名前入り） | 「この項目は〜」。エラーを欄のすぐ下に出すので、`attributes` の対応表は持たない。日本語の文言はフレームワークが持ち、`lang/ja/validation.php` には変えるものだけを書く | `rules.md` |
| 選択肢 | 各自で書く | `code_table()`・`code_label()` を使う。列挙型・`code/*.csv`・DB のどれから作っても同じ。選んだ値かの判定は `is_match()` | `code-table.md` |

## DB とモデル

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| テーブルの名前 | `members` など | 業務のテーブルは `t_members` のように `t_` を付ける。フレームワークのテーブルは付けず、パッケージの側にマイグレーションがある | `rules.md`・`table.md` |
| 外部キー制約 | 使うことが多い | 付けない。関連の片付けはコードで行う | `rules.md` |
| ★ モデルを足すとき | ― | `AppServiceProvider` の `Relation::enforceMorphMap()` に足す。載っていないモデルは、最初に保存や削除をしたときに例外で止まる | `app/Providers/AppServiceProvider.php` |
| 状態の列 | ― | `tinyint` にし、進む順に1から振り、止める・やめる状態は9。意味は列挙型に書く | `rules.md` |
| id の始まり | 1から | `neobit:set-next-id` で、区切りのよい番号から始められる | `table.md` |

## ログイン

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| 仕組み | Breeze・Fortify など | 使わない。コントローラーとフレームワークのトレイトで組んでいる | `login.md` |
| ガード | `web` | `web`（個人会員）・`admin`（スタッフ）・`company`（企業会員）。ログインしていないときの飛び先は、ルートの名前で分ける | `member-types.md`・`bootstrap/app.php` |
| ログインの記録・信頼するプロキシ | `AppServiceProvider` や `bootstrap/app.php` に書く | どの案件でも同じなので、フレームワークの `NeobitServiceProvider` が行う。`AppServiceProvider` には、サイトで決めるものだけを書く | `structure.md` |
| ★ パスワードの再設定 | `password_reset_tokens` のトークンを URL で送る | メールで確認コードを送り、コードと新しいパスワードを入れてもらう。テーブルはあるが使っていない | `login.md` |
| パスキー | ― | `laravel/passkeys` を使う。パッケージのルートは1つのガードだけが前提なので、フレームワークが止めて、自前のルートにしている | `two-factor.md` |
| 2段階目 | ― | パスワードを通った後の中間の状態は、ミドルウェアではなくセッションで判定する | `two-factor.md` |
| 古いパスワード | ― | 既存のシステムから移したパスワードは、`LegacyPasswordUserProvider` が次のログインで今の方式に置き換える | `legacy-password.md` |

## メール・キュー・エラー

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ★ メール | Mailable と Blade の画面 | `resources/mail-templates/` のテンプレートに、送信元・宛先・件名・本文を書く（`MailTemplate`）。ファイルに書かず、メモリの上で展開する | `mail.md` |
| ★ キュー | `queue:work` を常駐させる | スケジューラーが毎分 `queue:work --stop-when-empty` を動かす。常駐の仕組みは要らない。手元で試すときは同じコマンドを直に流す | `queue.md` |
| cron の無いサーバー | スケジューラーは動かない | `CRON_ENABLED=false` にすると、サイトへのアクセスを契機に予定を動かす | `scheduler.md` |
| ★ 処理されなかった例外 | `error` で記録する | `critical` で記録し、エラーの通知のメールを送る | `error-notify.md` |
| エラーの画面 | Laravel の英語の画面 | 日本語の独自の画面（`neobit::layouts.error`）。外のサーバーが落ちても崩れないよう、CSS は画面の中に書く | `blade.md`・`docs/error-pages-spec.md` |

## 画面とテスト

| 項目 | Laravel 標準 | memsys | 詳しくは |
|---|---|---|---|
| ★ 訪問者の側の画面 | レイアウトを `@extends` で継承する | `<!DOCTYPE html>` から `</html>` までを1つのファイルに書き、`_common_head` などの部品を `@include` する。`@push` は使わない。管理画面は `@extends('layouts.admin')` | `blade.md` |
| CSS | Tailwind | Bootstrap（CDN）。Tailwind のクラスは使わない | `rules.md` |
| ★ 画面のコメント | `<!-- -->` や `/* */` も使う | `{{-- --}}` だけ。`<style>`・`<script>` の中でも同じ | `rules.md` |
| 変えられない値 | hidden で送る | `name` の無い `disabled` の欄で見せ、値はサーバーの側で決める | `rules.md` |
| 画面ごとの JS | `resources/js/` に置き、Vite でまとめる | `public/js/` に置き、`<script type="module" src="{{ asset_ts('js/…') }}">` で読み込む。スクリプトどうしは `import` せず、渡す部品は `window` に置く | `blade.md` |
| ★ テストの更新の送信 | そのまま送る | `TestCase::formHash()` で編集の画面のハッシュを取って付ける。断られたときの知らせは `session('error')` なので、`assertSessionHasNoErrors()` では見つからない | `docs/form-hash-spec.md` |
