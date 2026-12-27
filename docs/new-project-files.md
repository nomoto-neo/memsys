# 新しいプロジェクトで書き換えるファイル

ネオビットフレームワークを新しいプロジェクトに展開するときに、書き換えることになるファイルをまとめたものです。2026-10-05 の時点の、見本のサイト（memsys）のコードを調べた結果です。

コントローラー・モデル・ルート（`routes/`）・`.env`・`resources/`・`code/` は、プロジェクトごとに書くのが前提なので、ここには載せていません。載せているのは、それ以外で触ることになるファイルです。

## 1. コーナーやテーブルを足すたびに触るもの

| ファイル | 触る内容 |
|---|---|
| `database/migrations/`・`seeders/`・`factories/` | テーブル、初期データ |
| `app/Enums/` | そのサイトの選択肢（権限、状態など）。`AppOperationLogModel` は、モデルを足すたびに1行足す |
| `config/neobit.php`（`code_table.db`・`code_table.method`） | DB で管理するコード表を足すたびに、`code_table.db` に1行足す。名前と、コード値を固定するか。ほかのテーブルから作るコード表は、`code_table.method` にクラスとメソッドの名前を足す |
| `app/Providers/AppServiceProvider.php` | モデルの短い名前の一覧（`enforceMorphMap()`）。載っていないモデルを使うと例外になる |
| `app/Policies/` | 1件ごとの権限、非公開のファイルを見てよいか |
| `app/Rules/` | そのサイトだけの検証（電話番号など） |
| `lang/ja/validation.php` | フレームワークの日本語の文言から変えるものだけを書く。ほかの項目と比べるルールを使ったときは、`custom` に文言を足す |
| `routes/console.php`・`app/Console/Commands/` | 定期的な処理を足すとき |

## 2. プロジェクトの最初に1回だけ触るもの

| ファイル | 触る内容 |
|---|---|
| `config/auth.php` | ログインできるモデル（今は `Member`・`CompanyUser`・`Staff`） |
| `config/mail.php` | 送信元の既定の値（`staff@example.com`）。実際の値は `.env` の `MAIL_FROM_ADDRESS` に書く |
| `phpunit.xml` | テスト用の DB の名前（`memsys_testing`） |
| `config/neobit.php` の `form` の節 | 必須マークの HTML |
| `config/neobit.php` の `upload` の節 | アップロードできるファイルの種類と、大きさの上限。CSV の取り込みの上限もここ |
| `resources/pdf-sheets/` | 定型紙の PDF。見本の `resume_a4.pdf`（厚生労働省の履歴書様式例）は動きを見せるためのものなので、使わないなら消し、使うならその案件の定型紙に差し替える |
| `config/neobit.php` の `auth` の節 | 既存のシステムから会員を移すサイトでは、古い方式のパスワードの種類（`legacy_passwords`）。新しく始めるサイトは、書かない |
| `config/site_login.php` | 企業会員のあるサイトでは、申請の通知の宛先（中身は `.env`）。既存のシステムから企業を移すサイトでは、初回のログインで照合する列（`identity_check_column`） |
| `config/site_contact.php`・`config/services.php` | お問い合わせの宛先、Turnstile の鍵（中身は `.env`） |
| `bootstrap/app.php` | `FrameworkMiddleware::loginRedirects()` に渡すルート名、ミドルウェアの短い名前 |
| `composer.json`・`package.json` | プロジェクトの名前。`composer.json` の `post-update-cmd` の `neobit:publish` は残す（フレームワークを更新したときに、設定の見本とメールのテンプレートの変更を取り込むため。利用ガイドの settings.md） |
| `public/favicon.ico` | サイトのファビコン。見本のサイトのものは、紺の角丸に白の「N」のダミー |
| `neobit-publish.json` | 書き換えない。見本のサイトから写したまま使う。`neobit:publish` が、写したファイルに手を入れたかどうかを判断する記録 |
| `config/neobit.php` の `seo` | サイトマップに載せるページとモデル、検索に出さないルート、robots.txt で巡回させない場所、管理画面の「SEO設定」に出すページ（`page_routes`）、リダイレクトを使うか（`redirects`）、既定の説明文と画像、構造化データの運営者の名前とロゴ |
| `docs/project-overview.md` | そのプロジェクトの概要（何のプロジェクトで、どんな構成か）。`CLAUDE.md` は、どのプロジェクトでも共通の決まりなので書き換えない |
| `docs/` のそのほかの文書 | そのプロジェクトの設計や記録。`docs/laravel-rules.md` は、Laravel の決まりなのでそのまま使う。ネオビットフレームワークの決まり・利用ガイド・名前の一覧は、パッケージ（`vendor/neobit/core/docs/`）にあるので写さない |

## 3. 共通部品なのに、このサイトの形が入っているもの

`packages/neobit/core/` は「どのプロジェクトでもそのまま使う」前提ですが、スタッフの構成や、ルートの名前を直接書いているものがあります。次のプロジェクトも「スタッフがいて、ルートの名前も同じ」なら、どれも直さずに使えます。スタッフのモデルの名前が違うサイト（`Admin` など）では、ここを直すことになります。

### ログインする人は、名指ししていない

ログインする人（`Member`・`CompanyUser`・`Staff`）は、共通の型 `LoginAccount` で受け取ります。ガード・ルート・メールのテンプレートの名前は、モデルの「種類の名前」から決まりで作るので、共通部品に会員のモデルやルートの名前は書いていません。会員のモデルを足したり外したりするときに触る所は、利用ガイドの member-types.md にまとめてあります。

- 企業会員を使わないサイトで消すもの：member-types.md の「企業会員を使わないサイト」
- 個人会員をログインID でログインさせるサイトで直すもの：member-types.md の「個人会員をログインID でログインさせるサイト」
- 会員の種類をもう1つ足すときに触るもの：member-types.md の「会員の種類をもう1つ足すとき」

### ログインする人の受け取り方

2段階認証・信頼済み端末・パスキー・パスワードを変えた後始末（`PasswordChange`）の部品は、スタッフを名指ししていません。相手を、ログインする人の共通の型（`LoginAccount`）で受け取ります。スタッフのモデルの名前が違うサイトでも、そのモデルが `LoginAccount` を実装していれば使えます。

### モデルの種類ごとの一覧を持っているもの

モデルを足したり外したりしたら、ここも合わせます。

| 部品 | 持っているもの |
|---|---|
| `AppServiceProvider`（`enforceMorphMap()`） | モデルの短い名前 |
| `AppOperationLogModel` | 操作ログに残すモデルの種類と、操作した人になれる種類 |
| `OperationLog::modelNames()` | 画面に出す名前の読み方（スタッフ・個人会員・企業・企業の担当者） |
| `config/neobit.php` の `cleanup` の節（`tasks`） | プロジェクトの片付け（お問い合わせ） |

管理画面の「ベーシック認証」を使うサーバーでは、サーバーで `php artisan neobit:basic-auth` を実行し、出力を VirtualHost に組み込みます（利用ガイドの basic-auth.md）。訪問者画面と管理画面のほかに掛ける場所は、`config/neobit.php` の `security.basic_auth_areas` に、認証なしで開ける URL は `security.basic_auth_open_paths` に書きます。変えたら組み込み直します。

`public/.htaccess` は、Laravel の決まりの「末尾の / を外す」決まり（Redirect Trailing Slashes）を消してあります。その働きはリダイレクトのミドルウェア（`ApplyRedirects`）が受け持つので、Laravel の新しい版の `.htaccess` に差し替えるときも、この決まりは戻しません。

`public/.htaccess` と `public/index.php` は、公開ディレクトリの HTML と古い PHP も入口の見張りを通して返す形にしてあります（利用ガイドの public-files.md）。`.htaccess` は `.html`・`.htm`・`.shtml`・`.php` とディレクトリの URL も `index.php` に回します。`index.php` は、頭で入口の見張りの `gatekeeper.php` を読み（利用ガイドの ip-block.md）、Composer を読む前に `PublicFiles::serve()` を呼びます。Laravel の新しい版のものに差し替えるときも、この2つは戻しません。

### ルートやビューの名前を直接書いているもの

どれも、部品と組で使う、フレームワーク自身のルートとビューです。業務の画面のルート名は、部品には書いていません。

| 部品 | 書いてある名前 |
|---|---|
| `AdminRequestLimit` | ビュー `neobit::admin.too_many_requests` |
| `CsvImport` | ビュー `neobit::admin.csv_import.form`・`confirm` |
| `UploadFilePath` | `uploads.show`・`uploads.tmp` |

管理画面の URL は、`config/neobit.php` の `route.admin_path` で決めます（既定は `app/admin`）。変えたら、`php artisan neobit:basic-auth` の出力を VirtualHost に組み込み直します（利用ガイドの settings.md の「管理画面の URL」）。

Laravel を公開ディレクトリの外に置けないレンタルサーバーでは、本体を公開ディレクトリの `app/system/` に置き、`index.php` を書き換えます。手順と、置いた後に外から確かめることは、利用ガイドの security.md の「Laravel を公開ディレクトリの外に置けないサーバー」にあります。

`storage/` のほかに apache が書き込むディレクトリがある案件では、プロジェクトの直下の `set_permissions.writable` に書きます（利用ガイドの deploy.md の「サーバーの権限」）。

WordPress を置く案件では、`config/neobit.php` に `wordpress` の節に項目を書き、サーバーごとの `.env` に `WORDPRESS_GATEKEEPER`（`prepend` か `wp-config`）を書きます。`public/.htaccess` には WordPress に回す URL の決まりを、`public/` には `wordpress.php` を置きます（利用ガイドの wordpress.md）。

改ざん監視を使うサーバーでは、コードを更新する利用者の crontab に `neobit:file-watch` を3行（5分ごと・1日1回の `--full`・毎分の `--approve`）と、画面を作り直す `neobit:rebuild` を1行（毎分）書き、`.env` の `VIEW_CHECK_CACHE_TIMESTAMPS` を `false` にし、`php artisan neobit:file-watch --init` で基準を作ります（利用ガイドの file-watch.md）。鍵のファイルの名前は `config/neobit.php` の `file_watch.release_file`（既定は `.version`）で、案件ごとに変えられます。管理画面の「改ざん監視」を使うときは、`routes/admin.php` の管理者だけのグループにルートを1行書き、管理画面のメニューに足します。

## サーバーへ送らないもの

プロジェクトのファイルのうち、サーバーへ送ってはいけないものです。サーバーごとに作るためです。

- `bootstrap/cache/*.php` と `bootstrap/cache/views/`（サーバーで作る。`bootstrap/app.php` などは送ってよい）
- `.env`（サーバーごとに別）
- `〜.pkgnew`（`neobit:publish` が置く見比べ用のファイル。見比べたら消す）

サーバーへ送った後に実行するコマンドは、利用ガイドの deploy.md にあります。
