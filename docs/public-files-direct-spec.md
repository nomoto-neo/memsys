# 仕様メモ：公開ディレクトリの HTML と古い PHP を、Laravel を起動せずに返す（public-files-direct）

- 実装プロンプト：`docs/prompt/public-files-direct.md`（git で管理しない）
- 前の形：`docs/public-files-spec.md`（Laravel を通してから返す形）
- 実装完了日：2026-12-02
- 後の変更：`.shtml` も返し、HTML の SSI の `#include` を展開するようにした（`docs/ssi-include-spec.md`）。実在するディレクトリの URL で末尾の `/` を外さない例外を、`RedirectResolver::trimsTrailingSlash()` に置いた（`docs/core-v1-0-1-spec.md` の9）

## A. 概要

**目的・解決する課題**

- 公開ディレクトリに実在する `.html`・`.php` も、Laravel を起動し、全体のミドルウェアを通してから返していた。静的なページに人が集まると、PHP-FPM のプロセスが Laravel の起動と DB の問い合わせ（キャッシュの置き場所が DB）で埋まり、管理画面も含むサイト全体が遅くなる
- 実在するファイルに要る守りは、IP ブロックとメンテナンス中の画面（入口の見張りが Laravel の前で判断している）と、守りのヘッダーだけ。リダイレクトは無い URL のためのものなので、実在するファイルには要らない
- Laravel のルートを実在するファイルより先にしていたのは、Laravel の標準（`.htaccess` の `!-f`・`!-d`）と逆の順だった

**やったこと**

- 入口の `public/index.php` が、見張りの後、Composer を読む前に `PublicFiles::serve()` を呼び、実在するファイルを返す。当たらなければ、標準の `$app->handleRequest()` に渡す
- 当たる順を、見張り → 実在するファイル → リダイレクト → Laravel のルート にした
- Laravel を通して返す作り（`PublicFileController`・`PublicScriptResponse`・`PublicFiles::handle()`・フォールバックのルート `public-files`・固定ページから渡す処理）を消した
- 守りのヘッダーの定数を `Gatekeeper` に移し、見張りが止めた 404・503 と、公開ディレクトリのファイルにも付けた
- リダイレクトの登録の確かめから、Laravel のルートとの重なりと、新しい URL が開けるかを外した。「URLを試す」の結果も、それに合わせて減らした

| 範囲 | 変えたもの |
|---|---|
| フレームワーク | `src/Http/PublicFiles.php`（書き直し）・`src/Security/Gatekeeper.php`・`gatekeeper.php`（コメント）・`src/Http/Middleware/SecurityHeaders.php`・`ApplyRedirects.php`・`src/Seo/RedirectChecker.php`・`src/Http/Controllers/RedirectController.php`・`routes/web.php`。消したもの：`src/Http/PublicScriptResponse.php`・`src/Http/Controllers/PublicFileController.php`。利用ガイド（guide.md・public-files.md・redirect.md・ip-block.md・settings.md・security.md・structure.md・scheduler.md・names.md） |
| memsys | `public/index.php`・`app/Http/Controllers/PageController.php`・`check_latest.sh`・テスト（下の G）・`docs/new-project-files.md`・`docs/gatekeeper-spec.md`・`docs/redirects-spec.md`・`docs/public-files-spec.md`・`docs/project-overview.md` |

## B. 実装仕様

**当たる順**

| 順 | 当たるもの | 判断するところ |
|---|---|---|
| 1 | IP ブロックとメンテナンス中の画面 | 入口の見張り（`gatekeeper.php`・`Gatekeeper::guard()`） |
| 2 | 公開ディレクトリに実在するファイル | `PublicFiles::serve()` |
| 3 | リダイレクト | `ApplyRedirects`（全体のミドルウェア） |
| 4 | Laravel のルート | ルーティング |

**`public/index.php`**

1. `gatekeeper.php` を読む（今までどおり）。止めるならここで終わる
2. `storage/framework/maintenance.php`（Laravel の `php artisan down --render`）を読む（今までどおり）
3. `src/Http/PublicFiles.php` を `require` し、`PublicFiles::serve(__DIR__, dirname(__DIR__))`。`.php` のパスが返れば、グローバルの場所で `require` して `return`
4. Composer と Laravel を読み、`$app->handleRequest(Request::capture())`

- `index.php` の変数は `$neobitGatekeeper`・`$neobitPublicFiles`・`$neobitPublicScript`。古い `.php` と同じグローバルの場所で動くため
- 置き方 B（本体を `app/system/` に置く）は、2つめの引数を `__DIR__.'/app/system'` にする（利用ガイドの security.md）

**`PublicFiles`**（Composer を読む前に動くので、Laravel の関数・クラスを使わない）

| メソッド | 役割 |
|---|---|
| `serve()` | 入口から呼ぶ。`find()` で返すものを決め、ヘッダーと本文を送る。`.php` はパスを返す |
| `find()` | URL のパス（`%` を戻した形）・公開ディレクトリ・本体・管理画面の URL から、`[HTML・SCRIPT・ADD_SLASH, パス]` か `null`（Laravel に渡す）を返す。テストできるよう、送ることと分けた |
| `isNotModified()` | `If-Modified-Since` とファイルの更新の日時を比べる |

`find()` の答え

| URL | 答え |
|---|---|
| `/page.html`・`/old.htm`・`/old.shtml` | HTML |
| `/inquiry/index.php` | SCRIPT |
| `/about/`（中に index がある） | index.html・index.htm・index.shtml・index.php の順に最初のもの |
| `/about`（中に index がある） | ADD_SLASH（`/about/` へ 301。クエリは引き継ぐ。`Location` はパスだけ） |
| `/empty/`・`/empty`（中に index が無い） | null |
| `/page.html/`（ファイルに末尾の `/`） | null。Laravel の `ApplyRedirects` が `/` を外して移す |
| `/`・`/index.php`・`storage/`・`build/`・`.` で始まる名前・公開ディレクトリの外・管理画面の URL の下・本体の中・ほかの拡張子・無いもの | null |

送るもの

- どれにも `Gatekeeper::sendSecurityHeaders()`（`X-Frame-Options`・`X-Content-Type-Options`・`Referrer-Policy`、HTTPS なら `Strict-Transport-Security`）
- HTML：`ini_set('default_charset', '')` の後に `Content-Type: text/html`（PHP が charset を足すのを止める）、`Last-Modified`、304 か中身
- `.php`：作業のディレクトリをそのファイルのディレクトリにし、`$_SERVER['SCRIPT_FILENAME']`・`SCRIPT_NAME`・`PHP_SELF` をそのファイルにする。`Content-Type` とエラーの扱いは PHP と php.ini のまま

見張りの状態が無いとき（`Gatekeeper::state()` が null）

- 当たるファイルがあれば、503・`text/plain`・本文 `Service Unavailable`。PHP のエラーログに「入口の見張りの状態（storage/app/gatekeeper/state.json）が無いため、公開ディレクトリのファイルを返せません。php artisan neobit:gatekeeper --export を実行してください。」
- 当たるファイルが無ければ、Laravel に渡す。Laravel の側（`RejectBlockedIp`）が状態を書き出し直す

**`Gatekeeper`**

- `SECURITY_HEADERS`・`HSTS`：`SecurityHeaders` から移した定数。`SecurityHeaders` もこれを使う
- `guard()`：読んだ状態を覚え（`state()` で返す）、止める応答にも守りのヘッダーを付ける
- `isSecure()`：Laravel の `TrustProxies` を通した後の `$request->isSecure()` と同じ答え。信頼するプロキシから届いたときだけ `X-Forwarded-Proto` の最初の値を見て、ほかは `HTTPS` のサーバー変数
- 信頼するプロキシの書き方を一覧に直す処理を、`clientIp()` から `proxyRanges()` に分け、`isSecure()` と共に使う

**リダイレクト**

- `RedirectChecker`：確かめは、形・二重の登録・自分へのリダイレクト・輪とつながりだけ。`conflictingRoutes()`・`targetErrors()`・`opensPage()`・`MAX_LISTED_ROUTES` を消した。Laravel のルートを見なくなった
- 「URLを試す」：登録に当たらなければ、「末尾の / を外して … へ移ります。」か「リダイレクトしません。」
- `ApplyRedirects`：公開ディレクトリに実在するディレクトリの URL では、末尾の `/` を外さない。index のあるディレクトリは Laravel に届かない。index の無いディレクトリは `/` の付いたまま Laravel のルートへ渡り、同じ名前のルートが無ければ 404 になる。Apache（mod_dir）が `/` を付けるので、外すと転送が終わらなくなるため

## C. 前提・依存

- `public/.htaccess` は変えていない。今までどおり、`.html`・`.htm`・`.php` とディレクトリの URL を `index.php` に回す
- 入口の見張りの状態（`state.json`）の `admin_path` で、管理画面の URL の下を外す
- URL のパスは、見張りと同じく `REQUEST_URI` から取る。サブディレクトリに置くサイトは、見張りと同じく考えていない
- パッケージの追加・更新は無い

## D. 設計判断とトレードオフ

| 判断 | 選んだもの | 選ばなかったもの |
|---|---|---|
| 実在するファイルの返し方 | 見張りの後、Laravel を起動せずに PHP で返す | Apache に直接返させる（標準の `.htaccess`）：一番軽いが、`.html` に IP ブロックもメンテナンスも掛からない。公開前のデモで静的なページが見えてしまう |
| 当たる順 | 実在するファイルが Laravel のルートより先 | Laravel のルートが先（前の形）：置いたファイルでフレームワークの画面を乗っ取れないが、公開ディレクトリに置けるのは FTP で作業する人だけで、標準の Laravel・ほかのフレームワークとも逆になる |
| 状態が無いとき | 503 にしてエラーログに直し方 | Laravel を通して返す保険（前の作り）を残す：そのためだけのコードが残る。状態が無いのは設置の直後か `storage/` を消したときだけで、Laravel の画面を1回開けば直る |
| 503 の本文 | `Service Unavailable` だけ | 直し方を画面に出す：外から作りが分かる |
| 守りのヘッダー | `Gatekeeper` の定数を、ミドルウェアと見張りの両方で使う | Apache の `Header` に任せる：設定が2か所に分かれ、Laravel の応答と食い違いやすい |
| リダイレクトの登録の確かめ | 書き方と登録どうしの関係だけ | Laravel のルートとの重なり・新しい URL が開けるか（前の形）：引数のある画面は確かめられない中途半端な確かめで、リダイレクトは mod_rewrite の代わりなので、当たる順を書けば足りる |
| 実在するファイルの URL を古い URL に登録したとき | 確かめを足さず、当たる順として利用ガイドに書く | 登録のときに断る：クエリ付きの URL などは確かめられず、コードだけが増える |
| 古い `.php` の `exit` | そのまま使える | `return` に書き換えてもらう（前の形）：Laravel の後片付けが無くなったので要らない |

## E. 課題・懸念点

| 重さ | 中身 |
|---|---|
| 中 | `public/.htaccess` と、Apache・PHP-FPM の上での動きは、PHPUnit では確かめられない。組み込みのサーバーで同じ順の入口を動かして確かめたが、開発サーバーでの確かめ（下の G）が要る |
| 中 | 案件の `public/index.php` を写し直す必要がある。写さないと、`PublicFiles::handle()` が無くなっているので、エラーになる |
| 低 | 実在するファイルへのアクセスでは、アクセスでの予定の実行（cron の無いサーバー）が動かない。静的なページばかりのアクセスになる案件は少ないと見ている |
| 低 | 「URLを試す」は、実在するファイルがあるかを見ない。実在するファイルの URL に登録したリダイレクトも「移ります」と出る。当たる順は利用ガイドに書いた |
| 低 | PHP の組み込みのサーバーでは、実在するファイルの URL（`/build/manifest.json` など）で `SCRIPT_NAME` がそのファイルになり、Laravel がトップページを返す。Apache では起きない。前からのもの |

## F. セキュリティ・権限・データ整合性の注意

- 見張りの状態が無いときは、実在するファイルを返さない（止める側に倒す）
- 返さない場所（`storage/`・`build/`・`.` で始まる名前・管理画面の URL の下・本体の中・公開ディレクトリの外・シンボリックリンクで外へ出るもの）は、前の形と同じ
- `PublicFiles.php` は Composer を読む前に動くので、Laravel の関数・クラスを使わない。Laravel の側から読まれても、同じクラスとして使える
- 301 の `Location` はパスだけにした。`Host` のヘッダーを使わないため

## G. テスト状況

- `tests/Unit/PublicFilesTest.php`（4件）：返すファイル、ディレクトリの index と 301、返さない場所（置き方 B の本体の中を含む）、304 の比べ方
- `tests/Feature/PublicFilesTest.php`（6件）：PHP の組み込みのサーバーで、`public/index.php` と同じ順の入口を動かす
    - HTML の本文・`Content-Type: text/html`（charset なし）・守りのヘッダー・304
    - ディレクトリの 301（クエリを引き継ぐ）と index
    - 古い `.php` の `PHP_SELF`・`SCRIPT_NAME`・作業のディレクトリ・グローバル変数・POST
    - Laravel に渡す URL（`/`・`/index.php`・無いもの・index の無いディレクトリ・末尾に `/` のファイル・`build/`・管理画面の下・ルートの URL）
    - メンテナンス中と IP ブロックで、実在するファイルも止まり、止めた応答にも守りのヘッダーが付く
    - 状態が無いとき、実在するファイルは 503、無いものは Laravel
- `tests/Unit/GatekeeperTest.php`：`isSecure()`（直接の HTTPS・信頼するプロキシ・信頼しない相手）
- `tests/Feature/GatekeeperStateTest.php`：`isSecure()` が、Laravel の `TrustProxies` を通した後の `$request->isSecure()` と同じ答えになること（10通り）。プロンプトに無かったが、`clientIp()` と同じ確かめ方で足した
- `tests/Feature/RedirectTest.php`：今ある画面との重なりと、開けない新しい URL の確かめを外し、それらが登録でき、リダイレクトがルートより先に当たることを確かめる形にした。「URLを試す」の文を直した
- `tests/Feature/SecurityHeadersTest.php` は直していない。値を文字で確かめているので、定数を移しても同じ確かめになる
- 本物の `public/index.php` を組み込みのサーバーで動かし、実在する `.html`・ディレクトリの 301 と index・`/up`・無い URL の応答とヘッダーを見た
- 全体：606件のうち605件が通り、1件は飛ばした（前からのもの）。Pint を流した。`check_latest.sh` を手元で流し、NG が無い

**開発サーバーでの確かめ**（実行はお願いする。`$B` はサイトの URL）

変える前（送る前）に、負荷を測っておく。試しの HTML を公開ディレクトリに置き、Apache が直接返すファイル（`/favicon.ico` など）と比べる。

```bash
B=https://（サイト）
ab -n 1000 -c 20 $B/__bench.html     # 今の形（Laravel を通す）
ab -n 1000 -c 20 $B/favicon.ico      # Apache が直接返すもの
```

送った後、同じ `ab` をもう一度流し、`Requests per second` と `Time per request` を比べる。終わったら `__bench.html` を消す。

応答の確かめ

```bash
curl -sI $B/__bench.html            # 200・Content-Type: text/html（charset なし）・X-Frame-Options・Strict-Transport-Security・Set-Cookie が無い
curl -sI "$B/（index.html のあるディレクトリ）?x=1"   # 301・Location が / 付き
curl -sI $B/no-such.html            # 404（Laravel の画面。Set-Cookie あり）
curl -s  $B/up                      # up
```

- 管理画面の「アクセス制限」でメンテナンス中にし、許していない回線から `__bench.html` が 503 になること
- `php artisan neobit:gatekeeper` で状態に食い違いが無いこと

## H. 今後の改善提案・TODO

- 負荷の数字を見て、キャッシュの置き場所（DB）を変えるかを決める。Laravel を通る画面の重さは変わっていない
- `php artisan optimize`（ルートのキャッシュを含む）に切り替えるときは、`FrameworkRoutes::health()` の `PreventRequestsDuringMaintenance::except()` を `bootstrap/app.php` に移す
