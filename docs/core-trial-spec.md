# 仕様メモ：まっさらな Laravel に、パッケージだけを入れて動くかの確かめ（core-trial）

- 実装プロンプト：`docs/prompt/core-trial.md`（git で管理しない）
- 元にした形：`docs/packaging-plan.md` の段階5「配布の形」
- 確かめた日：2026-12-27

## A. 概要

**目的**

`neobit/core` を memsys から切り離し、案件と同じ取り込み方で新しい Laravel に入れて、次の3つを確かめる。足りないものの一覧を、利用ガイドの導入のページと、案件の雛形の材料にする。

1. 入れただけで壊れないか
2. 利用ガイドだけを見て組み込めるか
3. フレームワークの更新を、決めたとおりに受け取れるか

**結果**

| 段 | 結果 |
|---|---|
| 1. 入れただけの状態 | 壊れない。ただし、案件が知らないうちにパスキーの URL が7本開く |
| 2. 組み込み | 管理画面と、フレームワークの8つの画面が動く。ただし、利用ガイドだけでは組み込めない |
| 3. 更新の受け取り | 決めたとおりに動く。前の版にも戻せる |

`v1.0.0` の前に直すものは、E の「足りないものの一覧」の1〜8。この作業では、memsys のコードと利用ガイドは直していない。

## B. 確かめた形

| もの | 中身 |
|---|---|
| 試すサイト | `c:\Home\neobit\core_trial`。Laravel 13.49.0・PHP 8.3・MariaDB の `core_trial` |
| 配る用のリポジトリの代わり | memsys（566f63c）の写しから `git subtree split` で取り出した、一時ディレクトリの `core.git`。281ファイルで、memsys の側のファイルは混ざっていない |
| 取り込み方 | `composer.json` に vcs のリポジトリと `"neobit/core": "^1.0@beta"` |
| 動かし方 | PHP の内蔵サーバー。HTTP のスクリプトで一通り操作し、ブラウザ（Chrome）でも画面を見た |

試すサイトと DB は残してある。スタッフは `database/seeders/StaffSeeder.php` の試験用の2人（管理者とスタッフ）。

## C. 確かめた結果

### 段1：入れただけの状態

| 確かめたこと | 結果 | 補足 |
|---|---|---|
| `composer require` | 合格 | `vendor/neobit/core` は実物。Laravel は memsys（13.43.0）より新しい 13.49.0 |
| `php artisan migrate` | 合格 | Laravel の標準のテーブルとぶつからない |
| `config:cache`・`route:cache`・`view:cache` | 合格 | 通した後も画面が開く |
| `neobit:` のコマンド | 合格 | 組み込みがまだのときも、分かる文で終わる |
| `neobit:publish` | 合格 | 22ファイルを写し、2回目は何もしない |
| `/`・`/up`・`/sitemap.xml`・無い URL | 合格 | 404 は日本語の画面 |
| `/robots.txt` | 不合格 | まっさらな Laravel の `public/robots.txt` が返る。消すと、フレームワークのものが返る |
| 知らないうちに開いている URL | 不合格 | `laravel/passkeys` のルートが7本。`/passkeys/login/options` は、誰でも開けて 200 が返る |

### 段2：組み込み

| 確かめたこと | 結果 | 補足 |
|---|---|---|
| スタッフのログインとログアウト | 合格 | 認証アプリの登録まで。操作ログに、ログイン・ログアウト・ログインの失敗が残る |
| フレームワークの8つの画面 | 合格 | 全部開く。項目見出し・SEO 設定・リダイレクト・IPブロック・アクセス制限・ベーシック認証は、保存もできる。改ざん監視と操作ログは、表示まで |
| ログインしていない人・管理者でない人 | 合格 | ログイン画面へ移る・403 |
| 入口の見張り | 合格 | 止めた IP に 404。`bootstrap/app.php` を外した状態でも 404 が返るので、Laravel の手前で働いている。`/index.php/…` も 404 |
| 画面の JS・CSS | 合格 | 読み込みの失敗と、コンソールのエラーは無い |
| 組み込んだ後のキャッシュ | 合格 | 3つとも通り、同じ操作ができる |
| 利用ガイドだけで組み込めるか | 不合格 | `bootstrap/app.php`・`AppServiceProvider`・`config/auth.php` の全体が載っていない。memsys を見て写した |

### 段3：更新を受け取る（beta.1 から beta.2）

| 変えたもの | 結果 |
|---|---|
| 設定の見本に項目を足した（案件は手を入れてある） | 合格。案件のファイルは残り、`config/neobit.php.pkgnew` ができた |
| 既定の設定の値を変えた | 合格。案件のファイルを直さずに効いた |
| メールのテンプレートを変えた（案件は手を入れていない） | 合格。新しいものに置き換わった |
| CSS を変えた | 合格。`public/vendor/pkg/` に反映された |
| `post-update-cmd` から自動で動く、`--status`・`--diff` | 合格 |
| `.pkgnew` を片付けた後 | 合格。何も出ない |
| beta.1 へ戻す | 合格。写したファイルも元に戻り、段2の操作が通る |

戻すときは `composer update neobit/core --with "neobit/core:1.0.0-beta.1"` を使った。

## D. 案件の雛形に要るファイル

段2で用意したもの。会員・企業会員・ニュースは含まない。

| 作り方 | ファイル |
|---|---|
| memsys からそのまま写した | `public/index.php`・`public/.htaccess`・`config/view.php`・`lang/`・`app/Enums/StaffAcl.php`・`app/Models/Staff.php`・`t_staffs` のマイグレーション・`resources/views/layouts/admin.blade.php`・`resources/views/admin/` の `dashboard`・`auth/login`・`auth/login-verify` |
| 会員や企業会員の部分を削った | `bootstrap/app.php`・`app/Providers/AppServiceProvider.php`・`app/Http/Middleware/EnsureStaffIsManager.php`・`app/Http/Controllers/Admin/AuthSessionController.php`・`app/Enums/AppOperationLogModel.php`・`resources/views/admin/_menu.blade.php`・`routes/admin.php`・`database/seeders/StaffSeeder.php` |
| Laravel のものを直した | `config/auth.php`（`admin` のガード）・`config/app.php`（時刻）・`composer.json`（`post-update-cmd`）・`.gitignore`（`*.pkgnew`）・`.env`（`APP_LOCALE=ja`） |
| 消した | `public/robots.txt` |

## E. 足りないものの一覧

### `v1.0.0` の前に要るもの

| # | 内容 | 直す場所の案 |
|---|---|---|
| 1 | 導入の手順をまとめたページが無い | 利用ガイドに `install.md` を足す。D の表と、2・3・4・7 の案件ですることを載せる |
| 2 | `laravel/passkeys` の URL が、入れただけで開く。案件が `Passkeys::ignoreRoutes()` を書き忘れても、気付けない | `NeobitServiceProvider` で止め、モデルの差し替えも行う |
| 3 | 検証のエラーが英語で出る（`The ip field is required.`）。日本語の文言は memsys の `lang/ja/` にあり、配られない | パッケージに持たせるか、`neobit:publish` で写す |
| 4 | `bootstrap/app.php` と `AppServiceProvider` に、どの案件でも同じ内容を長く書く。ミドルウェアは種類と順番を間違えると守りが抜け、後から増えても全案件を直すことになる | 案件で変わらない分をフレームワークへ移し、案件は1行で呼ぶ。対象は全体のミドルウェア・`admin.ip` の優先の順・例外のレベル・ログインの記録・信頼するプロキシ・回数の制限 |
| 5 | 利用ガイドの「ファイル」の案内が、案件に無い `packages/neobit/core/…` を指す（入口と30ページの135か所） | `vendor/neobit/core/…` にそろえる |
| 6 | パッケージのコメントと文書が、配らない memsys の仕様メモ（`docs/two-factor-spec.md` など14か所）を指す | 要る内容を利用ガイドに書き、案内を外す |
| 7 | Windows で取り込むと、改行が CRLF になる（280ファイル）。今回の範囲では、動きに影響は無かった | `packages/neobit/core/.gitattributes` に `* text=auto eol=lf` を書く |
| 8 | 文書に、もう無いものが残っている。`settings.md` の機能の並びの `rebuild` と、`docs/new-project-files.md` の `package.json` | 当てはまる文書 |

4 は、案件が書くコードの形が変わる。`v1.0.0` の後では全案件の書き直しになるので、前に決める。

### 後でよいもの

| # | 内容 | 直す場所の案 |
|---|---|---|
| 9 | 項目見出しの更新が、操作ログに残らない。ほかの設定の画面の変更は残る | `CodeTableController` |
| 10 | `neobit:publish --diff` に、パッケージの変更と、案件が自分で変えた行が混ざって出る。変えた項目が多い案件ほど、新しい変更を見つけにくい | `PackagePublisher`。前の版との違いだけを出す形 |
| 11 | モデルの短い名前を登録する前に `neobit:reset-two-factor` を実行すると、「使える種類：」の後が空になる | コマンドの文 |

### 確かめて、問題が無かったもの

| 予想していたこと | 分かったこと |
|---|---|
| PDF の日本語の書体が、パッケージに入っていない | PDF を使わないサイトに14MBを持たせないための形で、`pdf.md` に書いてある。書体が無いときのエラーにも、置く場所と名前が出る |
| Laravel の `/up` が、apache の書けないサーバーでエラーになる | `structure.md` のとおり `FrameworkRoutes::health()` に替えれば当たらない。サーバーでの確かめはこれから |

## F. 設計判断とトレードオフ

- **パスの参照ではなく、版の付いた git から取り込んだ**。パスの参照はリンクで済まされ、足りないファイルや改行の違いに気付けないため
- **DB は MariaDB にした**。フレームワークのテーブルが `utf8mb4_bin` を使っていて、Laravel の既定の SQLite では案件と同じ確かめにならないため
- **見つけた問題は、その場で直さなかった**。直しながら進めると、足りないものの一覧から漏れるため

## G. 確かめていないこと

- サーバーでの動き：権限・PHP-FPM・Apache の決まり・`public/.htaccess`・サーバーの鍵での取得。モデルケースの仮 URL で行う
- 案件の側の組み込みのうち、エラーの通知（`config/logging.php`）、スケジュール（`routes/console.php`）、バックアップコードとパスキーの管理の画面、アップロード、書体を置いた後の PDF
- コーナーを1つ作る流れ。モデルケースで行う
- 改ざん監視の承認の操作と、実際のメールの送信（`MAIL_MAILER=log` にした）

手元の Windows では、最初の `neobit:file-watch --init` に4分以上かかった。入れたばかりのファイルを初めて読むためで、次の確かめは1秒で終わった。

## H. 今後の改善提案

1. E の1〜8を直す。4 は、案件が書く形を見本で決めてから始める
2. `core_trial` を beta.2 に相当する新しい版へ上げ、`bootstrap/app.php` と `AppServiceProvider` が短くなることと、利用ガイドだけで組み込めることを確かめ直す
3. D のファイルを元に、案件の雛形を作る
4. 版を出す手順（`tools/release-core.sh`）を作る
