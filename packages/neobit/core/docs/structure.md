[利用ガイド](../guide.md) ＞ ディレクトリとルート

# ディレクトリとルート

案件を始めるときに知っておく、ファイルの置き場所と、ルートの書き方の全体です。

## ディレクトリの構成

Laravel の標準の構成に、次のものを足しています。ディレクトリは、要るようになったときに作ります。

| 場所 | 中身 |
|---|---|
| `app/Http/Controllers/` | ルートから呼ばれるプログラム。サブディレクトリの分け方は案件ごとに自由。見本のサイトは、直下が訪問者と個人会員、`Admin/` が管理画面、`Company/` が企業会員 |
| `app/Services/` | 業務の処理をまとめたクラス。画面とコマンドの両方から呼ぶ処理を置く |
| `app/Enums/`・`code/` | 選択肢の定義。列挙型と、CSV で持つ区分表（[code-table.md](code-table.md)） |
| `routes/` | 画面の種類ごとのルート（下の「ルートのファイル」） |
| `resources/views/` | 画面のテンプレート（Blade）。サブディレクトリの分け方は案件ごとに自由。見本のサイトは、管理画面が `admin/`、企業会員が `company/`。どのコーナーからも使う部分ビューは、直下に `_` で始まる名前で置く |
| `public/js/`・`public/css/` | サイトのスクリプトと CSS。ビルドせずに、`asset_ts()` で読み込む。置き場所は例（[blade.md](blade.md)） |
| `public/vendor/pkg/` | フレームワークの JS・CSS。`neobit:publish` が写すので、手を入れない（[blade.md](blade.md)） |
| `resources/mail-templates/` | メールのテンプレート（[mail.md](mail.md)） |
| `config/neobit.php` | フレームワークの設定。変えられる項目が既定の値のままコメントで並び、案件で変えるものだけを生きた行にする（[settings.md](settings.md)） |
| `neobit-publish.json` | `php artisan neobit:publish` が、設定の見本とメールのテンプレートを写したときの記録。git で管理し、手で書き換えない（[settings.md](settings.md)） |
| `vendor/neobit/core/` | フレームワーク本体。直さない。この利用ガイドもここにある |

## ルートのファイル

ルートは4つのファイルに分けています。`bootstrap/app.php` が次の順に読み、URL の頭・ルート名の頭・ミドルウェアを、ファイルごとにまとめて付けます。ルートのファイルには、それより後ろの部分だけを書きます。ルートのファイルを増やす・減らすときは、`bootstrap/app.php` も直します。

| 順 | ファイル | 中身 | URL の頭 | ルート名の頭 | ミドルウェア |
|---|---|---|---|---|---|
| 1 | `routes/web.php` | 訪問者と個人会員 | — | — | `web` |
| 2 | `routes/company.php` | 企業会員 | `/company` | `company.` | `web` |
| 3 | `routes/admin.php` | 管理画面 | 設定の `route.admin_path` | `admin.` | `web`・`RestrictAdminAccess`（管理画面の IP アドレスの制限）・`NoIndexHeader`（検索に出さないヘッダー） |
| 4 | `routes/pages.php` | 固定ページ | — | — | `web` |

- 固定ページ（`/{slug}`）は、`/` を含む URL も受けます。ほかの画面より先に当たらないよう、最後に読みます。
- 同じファイルの中でも、`/news/csv` のような固定の URL は、`/news/{news}` のような値を受ける URL より前に書きます。後ろに書くと、`csv` が id として扱われます。
- 管理画面の URL の頭は、設定で変えられます（[settings.md](settings.md) の「管理画面の URL」）。ルート名は変わらないので、画面とコントローラーは `route('admin.news.index')` のようにルート名で書きます。
- ログインしていないときの移動先は、ルート名の頭で決まります。組み合わせは `FrameworkMiddleware::loginRedirects()` に書きます。見本のサイトの組み合わせです（`admin.*` は管理画面のログイン、`company.*` は企業会員のログイン、ほかは個人会員のログイン）。
- 管理画面のファイルは、`bootstrap/app.php` の `then:` の中で `FrameworkRoutes::admin(base_path('routes/admin.php'));` と読みます。表の URL の頭・ルート名の頭・ミドルウェアを、まとめて付けます。
- ルートのファイルを分けて足すときは、同じ種類の画面のファイルと同じ読み方をします。管理画面なら `FrameworkRoutes::admin()` で読みます。`Route::middleware('web')` で読むと、IP アドレスの制限が掛かりません。企業会員の頭を付け忘れると、ログインしていないときに個人会員のログインへ移ります。
- 死活監視の `/up` は、Laravel の `withRouting()` の `health: '/up'` ではなく、`bootstrap/app.php` の `then:` の中で `FrameworkRoutes::health('/up');` と書きます。どのグループにも入れません。

    | 項目 | 中身 |
    |---|---|
    | 返すもの | テキストの `up`（200）。JSON を求める要求には `{"status":"up"}` |
    | 失敗のとき | Laravel の `DiagnosingHealth` のイベントの受け手が例外を出すと、記録して `down`（500） |
    | 通るとき | `php artisan down` の間も、サイトのアクセス制限の間も通す |
    | 使わないもの | セッション・Cookie・画面 |

    Laravel の `health:` は、本体の Blade の画面を描きます。この画面は `php artisan view:cache` でコンパイルされず、apache がコンパイル済みの画面の場所に書けないサーバー（[deploy.md](deploy.md)）では、開くたびにエラーになるためです。外の監視サービスで本文を調べるときは、`up` が入っているかを見ます。

フレームワークも、自分のルートを読みます。案件で書く必要はありません。

- アップロードしたファイルの表示（`/uploads/...`）
- サイトマップ（`/sitemap.xml`）と `robots.txt`（[seo.md](seo.md)）

公開ディレクトリに実在する HTML と古い PHP は、ルートより先に、入口の `public/index.php` が Laravel を起動せずに返します（[public-files.md](public-files.md)）。

## フレームワークのミドルウェア

`bootstrap/app.php` の `withMiddleware()` で、次の1行を呼びます。

```php
->withMiddleware(function (Middleware $middleware) {
    FrameworkMiddleware::register($middleware);
```

次のミドルウェアが、この順で掛かります。順番に意味があるので、案件では並べません。

| 掛かる範囲 | ミドルウェア | 働き |
|---|---|---|
| 全部の URL | `RejectBlockedIp` | 止めている IP アドレスに 404 を返す（[ip-block.md](ip-block.md)） |
| 全部の URL | `RunScheduleOnRequest` | cron の動かないサーバーで、予定を動かす（[scheduler.md](scheduler.md)） |
| 全部の URL | `SecurityHeaders` | 守り方を伝えるヘッダーを付ける（[settings.md](settings.md)） |
| 全部の URL | `RestrictSiteAccess` | メンテナンス中の画面を出す（[access-restriction.md](access-restriction.md)） |
| 全部の URL | `ApplyRedirects` | 古い URL を移す。末尾の「/」を外す。公開ディレクトリに実在するディレクトリの URL では外さない（[redirect.md](redirect.md)） |
| `web` のグループ | `AjaxFormResponse` | 画面を読み直さずに送るフォームへの返事を、JSON に読み替える（[form.md](form.md)） |
| `web` のグループ | `NormalizeInput` | 入力の全角と半角をそろえる（[form.md](form.md)） |

- 案件のミドルウェアは、この後ろに `$middleware->append()` や `$middleware->web(append: …)` で足します。
- 短い名前（`$middleware->alias([...])`）は、1回の呼び出しにまとめて書きます。Laravel の `alias()` は、呼ぶたびに前の登録を捨てるためです。

## 管理画面のルートのグループ

`routes/admin.php` は、誰が開けるかでグループに分けています。

```php
// ログインしていないスタッフ：ログイン画面
Route::middleware('guest:admin')->group(function () { ... });

// ログイン中のスタッフ
Route::middleware(['auth:admin', 'auth.session', 'throttle:admin-screen'])->group(function () {
    // コーナーのルート（会員管理・ニュースなど）

    // 管理者だけ
    Route::middleware('acl.manager')->group(function () {
        // フレームワークの画面。使わない画面は、その行を消す
        FrameworkRoutes::codes('/codes');
        FrameworkRoutes::ipBlocks('/ip-blocks');
        // ...
    });
});
```

- 新しいコーナーのルートは、ログイン中のスタッフのグループに足します。管理者だけに見せるなら `acl.manager` のグループに足します（[authorization.md](authorization.md)）。
- `FrameworkRoutes` は、権限のミドルウェアを付けません。必ず `acl.manager` のグループの中で呼びます。渡す URL からルート名の頭が決まります（`/redirects` は `admin.redirects.`）。

---

[利用ガイドへ戻る](../guide.md)
