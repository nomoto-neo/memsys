# プロジェクトの概要（memsys）

このプロジェクトが何で、どんな構成かをまとめたもの。作業の決まりは `CLAUDE.md`、フレームワークごとの決まりは下の「使っているフレームワーク」が案内するファイルにある。

## 何のプロジェクトか

memsys は、ネオビットフレームワークの見本のサイト。ネオビットフレームワークは、Laravel の上に「コーナー（一覧・詳細・登録・編集・削除をひとまとめにした管理単位）を同じ型で作るための共通部品」を載せたもの。

見本として、会員制のサイトに要る機能をひととおり持っている。新しい案件は、このリポジトリを元にして作る。

## 使っているフレームワーク

| 使っているもの | 版 | 決まりを書いたファイル |
|---|---|---|
| Laravel（PHP） | Laravel 13 以上・PHP 8.3 以上 | `docs/laravel-rules.md` |
| ネオビットフレームワーク | このリポジトリが本体 | `vendor/neobit/core/docs/rules.md` |

- Laravel や PHP のコードを読み書きする前に、`docs/laravel-rules.md` を読む。Artisan・テスト・整形（Pint）・Laravel Boost の道具の使い方もここにある
- コントローラー・モデル・マイグレーション・Blade・共通部品を読み書きする前に、`vendor/neobit/core/docs/rules.md` を読む。このプロジェクトのコードは、ほとんどがこれに当たる
- 2つが食い違うときは、`vendor/neobit/core/docs/rules.md` を優先する
- 動作条件より古い版への配慮は要らない

そのほかに使っているもの。

- DB は MariaDB。CSS は Bootstrap（CDN）。JavaScript と CSS はビルドせず、npm と Vite は使わない
- テストは PHPUnit、整形は Laravel Pint

## ログインする人

ログインする人は3種類で、それぞれガードが分かれている。

| 人 | ガード | 画面 |
|---|---|---|
| スタッフ | `admin` | 管理画面（`/app/admin`） |
| 個人会員 | `web` | 会員登録・ログイン・マイページ |
| 企業会員（企業の担当者） | `company` | 企業会員の画面（`/company`） |

新しいコーナーを作るときに写す元は、ニュース・会員・スタッフ・カテゴリー。

## ディレクトリの構成

Laravel の標準の構成に、次のものを足している（各ディレクトリは、必要になった時点で作成する）。案件を始める人向けの説明と、ルートの書き方の全体は、利用ガイドの `vendor/neobit/core/docs/structure.md` にある。

| 場所 | 中身 |
|---|---|
| `packages/neobit/core/` | ネオビットフレームワークの共通部品。どのプロジェクトでもそのまま使う前提 |
| `app/Services/` | 業務の処理をまとめたクラス。画面とコマンドの両方から呼ぶ処理を置く |
| `app/Http/Controllers/Admin/`・`Company/` | 管理画面と企業会員の画面のコントローラー。直下は訪問者と個人会員の側 |
| `routes/` | 画面の種類ごとのルート。`web.php`（訪問者と個人会員）・`company.php`（企業会員）・`admin.php`（管理画面）・`pages.php`（固定ページ。最後に読む）。頭の URL・名前・ミドルウェアは `bootstrap/app.php` が付ける |
| `app/Enums/`・`code/` | 選択肢の定義。列挙型と、CSV で持つコード表 |
| `resources/views/` 直下の `_` で始まるビュー | どのコーナーからも使う部分ビュー |
| `public/js/` | 画面ごとの JavaScript。ビルドせずに、`asset_ts()` で読み込む |
| `public/vendor/pkg/` | フレームワークの JS・CSS。元は `packages/neobit/core/resources/` にあり、`php artisan neobit:publish` が写す。手を入れない |
| `resources/mail-templates/` | メールのテンプレート |
| `docs/` | このプロジェクトの文書（下の「文書」） |
| `tools/` | 開発の道具。使い方は、利用ガイドの tools.md。フレームワークの版を出す `release-core.sh` は `docs/release-core-spec.md` |
| `check_latest.sh` | サーバーへ送ったファイルが最新かを確かめるスクリプト |
| `set_permissions.sh` | サーバーのファイルの持ち主・権限・setgid・ACL を、決まった形にそろえるスクリプト（root で実行） |

## 文書

| ファイル | 中身 |
|---|---|
| `docs/project-overview.md` | このファイル |
| `docs/laravel-differences.md` | Laravel 標準と違うところの一覧。Laravel に慣れたエンジニアが、初めて触る前に読む |
| `docs/laravel-rules.md` | Laravel・PHP の決まり |
| `vendor/neobit/core/docs/rules.md` | ネオビットフレームワークの決まり |
| `vendor/neobit/core/guide.md` | ネオビットフレームワークの利用ガイド。入口に機能ごとの概要があり、使い方は `docs/` の下の機能ごとのファイルにある |
| `vendor/neobit/core/docs/names.md` | 案件のコードが名前で頼っている、フレームワークの部品の名前の一覧 |
| `vendor/neobit/core/CHANGELOG.md` | フレームワークの版ごとの変更の記録 |
| `docs/new-project-files.md` | 新しいプロジェクトに展開するときに書き換えるファイル |
| `docs/csv-import-spec.md` | CSV 取り込みの設計 |
| `docs/two-factor-spec.md` | 2段階認証の設計 |
| `docs/passkeys-spec.md` | パスキーの設計 |
| `docs/member-types-spec.md` | 個人会員と企業会員を共存させる設計 |
| `docs/newsletter-subscription-spec.md` | メルマガだけの申し込みと、会員・配信停止・一斉メールとのつながりの仕様メモ |
| `docs/repeatable-group-spec.md` | 子テーブル（1:多の子テーブルを、親と同じ画面で行を増減しながら入力して保存する部品。`ChildTables`）の仕様メモ |
| `docs/gatekeeper-spec.md` | 入口の見張り（IP ブロックとアクセス制限を、Laravel を起動する前に判断する `gatekeeper.php`）の仕様メモ |
| `docs/wordpress-coexist-spec.md` | WordPress との共存（WordPress にも入口の見張りと改ざん監視を効かせる）の仕様メモ |
| `docs/name-review-spec.md` | 配る前に、案件が頼る名前を総点検した結果の仕様メモ |
| `docs/config-split-spec.md` | フレームワークの設定を機能ごとに分け、案件を `config/neobit.php` の1ファイルにする形の仕様メモ |
| `docs/compiled-views-spec.md` | コンパイル済みの画面を Web の利用者から守る置き場所の仕様メモ |
| `docs/route-files-spec.md` | ルートのファイル分けと、フレームワークの画面を1行で書く `FrameworkRoutes` の仕様メモ |
| `docs/access-ip-comments-spec.md` | アクセス制限の IP アドレスのコメントと、画面の項目の名前の仕様メモ |
| `docs/access-restriction-split-spec.md` | アクセス制限を訪問者画面と管理画面で独立させ、メンテナンス中も通す URL を設定に移した仕様メモ |
| `docs/pdf-writer-spec.md` | PDF のデータを作る `PdfWriter` と、メールにデータで添付する形の仕様メモ |
| `docs/package-publish-spec.md` | 設定の見本とメールのテンプレートを写し、フレームワークの更新を `.pkgnew` で見比べる `neobit:publish` の仕様メモ |
| `docs/table2draft-spec.md` | テーブルからコーナーの下書き（コントローラー・モデル・入力欄の画面）を書き出す `tools/table2draft.php` の仕様メモ |
| `docs/error-pages-spec.md` | エラーの画面を日本語の独自の画面にし、メンテナンス中の画面とそろえた仕様メモ |
| `docs/public-files-direct-spec.md` | 公開ディレクトリに実在する HTML と古い PHP を、入口の見張りの後、Laravel を起動せずに返す形と、リダイレクトの確かめを減らした仕様メモ |
| `docs/ssi-include-spec.md` | 公開ディレクトリの HTML（`.shtml` を含む）の SSI の `#include` を、静的なファイルに限って PHP で展開して返す形の仕様メモ |
| `docs/form-hash-spec.md` | 同じレコードを2つの画面で編集したときに、後から保存したほうが先の保存を消さないよう `FormFlow` が断る仕組み（`__form_hash`）の仕様メモ |
| `docs/list-per-page-spec.md` | 一覧の1ページの件数を、定数 `PER_PAGE_OPTIONS` の選択肢から選べるようにした形（選択肢が1つなら固定）の仕様メモ |
| `docs/asset-ts-spec.md` | デザイナーが置くサイトの CSS・JS を、ビルドせずに公開ディレクトリから読み込み、更新日時を付けるヘルパー `asset_ts()` の仕様メモ |
| `docs/basic-auth-areas-spec.md` | ベーシック認証を設定で足したディレクトリにも掛け、Apache の決まりを `neobit:basic-auth` で書き出す形の仕様メモ |
| `docs/drop-npm-spec.md` | npm と Vite をやめ、フレームワークの JS・CSS を `neobit:publish` で `public/vendor/pkg/` へ写し、ビルドせずに `asset_ts()` で読み込む形にした仕様メモ |
| `docs/core-trial-spec.md` | まっさらな Laravel に `neobit/core` だけを入れて動くかを確かめた結果と、`v1.0.0` の前に直すものの一覧、案件の雛形に要るファイルの仕様メモ |
| `docs/core-install-spec.md` | 案件への組み込みを短くした（`FrameworkMiddleware`・`FrameworkRoutes::admin()`・`NeobitServiceProvider`・フレームワークが持つ日本語の文言）仕様メモ |
| `docs/release-core-spec.md` | フレームワークの版を、確かめて配る用のリポジトリへ渡す `tools/release-core.sh` と、版を出す手順の仕様メモ |
| `docs/common-parts-spec.md` | 訪問者と企業会員の画面を、丸ごとの HTML と `_common_` の部品で組み立てる形にした仕様メモ |
| `docs/core-v1-0-1-spec.md` | フレームワークの `v1.0.1` に入れる9件の直し（断ったときの戻り先・動画の全画面・日本語のページ送りなど）の仕様メモ |
| `docs/[スラッグ]-spec.md` | 機能ごとの仕様メモ。上の表に無いものも、この名前で置いてある。機能の実装の流れ（`CLAUDE.md`）で、実装の後に書く |
| `docs/packaging-plan.md` | フレームワークをパッケージに分ける計画書。方針と、段階ごとの状態 |
| `docs/prompt/` | 機能の実装プロンプト（依頼の内容）。git で管理しない |
| `docs/security-code-check.md` | コードのセキュリティを確かめる観点と、確かめた記録 |
| `docs/laravel-dependency.md` | Laravel の機能とパッケージへの依存の一覧。脆弱性が出たときに、影響があるかを判断するのに使う |
| `docs/security-external-check.md` | 設置したサイトを外から確かめる手順と、その記録 |
| `docs/security-issues.md` | まだ対応していないセキュリティ面の課題 |

## 開発と公開の環境

- 手元の開発環境は Windows 11（PowerShell）、PHP 8.3、MariaDB 10.11（`memsys_local`）。メールはレンタルサーバーの SMTP で実際に送る
- 本番・開発サーバーは自前の VPS で、AlmaLinux 10＋Apache＋PHP-FPM＋MariaDB。Laravel Cloud は使わない
- 手元の DB は `php artisan migrate:fresh --seed` で作り直せる前提。サーバーのデータは持ってこない（`APP_KEY` が違うので、暗号化した列を復号できない）
- サーバーへ送らないものと、送った後に実行するコマンドは、`docs/new-project-files.md` の末尾と利用ガイドの deploy.md にある
