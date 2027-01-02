[利用ガイド](../guide.md) ＞ 公開ディレクトリの HTML と古い PHP（PublicFiles）

# 公開ディレクトリの HTML と古い PHP（PublicFiles）

**ファイル**：`vendor/neobit/core/src/Http/PublicFiles.php`（冒頭のコメント）、入口の `public/index.php`・`public/.htaccess`

デザイナーが作った `.html` や、残しておく古い作りの `.php`（`contact/index.php` など）を公開ディレクトリに置くと、入口の見張り（[ip-block.md](ip-block.md)の「入口の見張り」）の判断の後、Laravel を起動せずに返します。IP ブロックとメンテナンス中の画面を、これらのページにも掛けるためです。Laravel を起動しないので、静的なページに人が集まっても、サイト全体が重くなりません。CSS・JS・画像は、今までどおり Apache が直接返します。

## 当たる順

| 順 | 当たるもの | 判断するところ |
|---|---|---|
| 1 | IP ブロックとメンテナンス中の画面 | 入口の見張り（`gatekeeper.php`） |
| 2 | 公開ディレクトリに実在するファイル | `PublicFiles::serve()` |
| 3 | リダイレクト（[redirect.md](redirect.md)） | `ApplyRedirects`（Laravel の全体のミドルウェア） |
| 4 | Laravel のルート | ルーティング |

実在するファイルは、リダイレクトと Laravel のルートより先です。Laravel の標準の `.htaccess` で、実在するファイルを Apache が先に返すのと同じ順です。たとえば `public/news/index.html` を置くと、`/news/` はそのファイルになります。

## `/index.php` の付いた URL

Laravel は、標準では `/index.php/news` を `/news` として開きます。入口の見張りが、これを受け付けないようにしています。URL の頭を見て決める守り（[basic-auth.md](basic-auth.md) の Apache の決まりなど）を素通りし、同じページの URL も2つになるためです。

| URL | 応答 |
|---|---|
| `/index.php/news`（`%2e` などの符号で書いたものも） | 404。見張りの状態が無いときも止めます |
| `/index.php` | `/` へ 301。クエリは引き継ぎます。古いサイトからのリンクのためです |
| `/inquiry/index.php` など、下のディレクトリの `.php` | そのファイルを動かします（下の「返し方」） |

## 返し方

- `.html`・`.htm`・`.shtml` は、中身を返します。中の SSI の `#include` は展開します（下の「SSI の #include」）。`Content-Type` に charset は付けず、ページの meta のとおりに読ませます（Shift_JIS のページのため）。変わっていなければ 304 を返します。
- ディレクトリの URL（`/about/`）は、`index.html`・`index.htm`・`index.shtml`・`index.php` の順に探します。末尾の `/` が無ければ（`/about`）、`/about/` へ 301 で移します。ページの中の相対のリンクを正しく解くためです。中に index が無いディレクトリは、Laravel に渡します。登録したリダイレクトにも同じ名前のルートにも当たらなければ、末尾の `/` を付けたまま 404 です。
- `.php` は、入口の `index.php` が**グローバルの場所で** `require` します。`global $db;` などのグローバル変数を当てにした書き方も、そのまま動きます。作業のディレクトリと `$_SERVER['PHP_SELF']`・`SCRIPT_NAME`・`SCRIPT_FILENAME` は、Apache が直接動かしたときと同じく、そのファイルになります。
- どれにも、守りのヘッダー（`X-Frame-Options` など。[settings.md](settings.md)）を付けます。中身は Laravel の画面に付けるものと同じです。
- 返さないもの：トップページ（`/`）、公開ディレクトリの外、`.` で始まる名前、入口の `index.php`、`storage/`（公開のアップロードの置き場所）と `vendor/`（フレームワークの JS・CSS の置き場所）の下、管理画面の URL の下、Laravel の本体を公開ディレクトリの中に置くサーバーでは本体の中。どれも Laravel に渡し、ルートが無ければ 404 です。
- 入口の見張りの状態（`storage/app/gatekeeper/state.json`）が無いときは、実在するファイルに当たっても返さず、503 にします。止めるべき人か分からないまま、ページを見せないためです。直し方は PHP のエラーログに書きます。`php artisan neobit:gatekeeper --export` を実行するか、Laravel の画面を1回開けば、状態が書き出し直されます。
- 実在するファイルへのアクセスでは、Laravel を通らないので、アクセスでの予定の実行（[scheduler.md](scheduler.md)）は動きません。

## ディレクトリと同じ名前のルート

公開ディレクトリに `public/foo/` があり、中に index が無いとき、ルート `/foo` の画面は `/foo/` で開きます。`/foo` を開くと、Apache が `/foo/` へ 301 で移すためです。

- **相対の書き方**：CSS や画像の相対の URL は、`/foo/` から解かれます。`img/a.png` は `/foo/img/a.png` です。
- **フォームの送信先**：`/foo` へ POST で送ると、送った中身が消えます。Apache が `/foo/` へ 301 で移し、ブラウザーが GET で開き直すためです。POST を受けるルートは、ディレクトリと違う名前にします。
- **canonical**：`seo('canonical')` は、`/` の無い `/foo` を出します。検索エンジンに伝える URL が、転送される側になります。

`/` の無い URL で開きたい画面は、CSS と画像を、ルートと違う名前のディレクトリに置きます。

## SSI の #include

古いサイトの、共通のヘッダー・フッターを読み込むページのため、`.html`・`.htm`・`.shtml` の中の `#include` を展開してから返します。Apache の mod_include は使いません。応答はすべて `index.php` を通るので、Laravel の画面にも掛かってしまうためです。

```html
<!--#include virtual="/inc/header.html" -->
<main>会社案内</main>
<!--#include file="footer.inc" -->
```

| 書き方 | 読む場所 |
|---|---|
| `virtual="/inc/header.html"` | 公開ディレクトリからの URL のパス |
| `virtual="side.html"`・`virtual="../inc/side.html"` | 命令を書いたファイルの URL のディレクトリから。`?` から後ろは捨て、`%` の符号は戻します |
| `file="parts/footer.inc"` | 命令を書いたファイルのディレクトリから。`/` で始まるものと `..` を含むものは書けません（Apache と同じ） |

- 展開するのは `#include` だけです。`#echo`・`#config`・`#exec`・`#if` などは書かれたまま残り、ブラウザにはコメントとして届きます。
- 読み込めるのは、拡張子が `html`・`htm`・`shtml`・`inc`・`txt` のファイルだけです。`.php` は動かさず、中身も読み込みません。ページとして返さない場所（`storage/`・`vendor/`・`.` で始まる名前・管理画面の URL の下・公開ディレクトリの外など）からも読み込みません。
- 読み込んだファイルの中の `#include` も展開します。中の相対の書き方は、読み込んだファイルの場所から解きます。入れ子は10段までで、自分を読み込む輪は止めます。
- 読み込めなかった命令の場所には、Apache と同じく `[an error occurred while processing this directive]` が入ります。どのページのどの命令が、なぜ読めなかったかは、PHP のエラーログに書きます。
- 文字コードは変えません。読み込むファイルは、ページと同じ文字コードで書きます。
- `Last-Modified` と 304 は、ページと読み込んだファイルのうち一番新しい更新の日時で判断します。共通の部分だけを直したときも、古い表示が残りません。

## 古い `.php` を置くときの決まり

- Laravel のセッション・CSRF の確かめ・入力をそろえる処理は通りません。`$_POST`・`$_GET` は送られたままの値で、セッションは PHP の `session_start()` をそのまま使えます。エラーの扱い（警告を出すか）も、php.ini のとおりです。
- `exit` と `die` は、そのまま使えます。守りのヘッダーは、動かす前に送ってあります。
- 入口の `index.php` の変数は、`$neobit` で始まる名前にしてあります。古い `.php` と同じグローバルの場所で動くので、同じ名前の変数を書き換えないようにするためです。
- ファイルを書き出すもの（Smarty の `compile_dir`・`cache_dir`、ログ、添付の一時ファイルなど）は、`storage/app/` の下にコーナーごとのディレクトリ（`storage/app/legacy/contact/` など）を作り、そこへ書き出すように設定を変えます。Web の利用者が書けるのは `storage/` の下（と `set_permissions.writable` に書いた場所）だけで、公開ディレクトリの中は `set_permissions.sh` を流すと読むだけに戻るためです。古い PHP の書き出し先を公開ディレクトリの中から動かせないときだけ、その場所を `set_permissions.writable` に書きます。公開ディレクトリの中に書ける場所を作ると、書き込んだファイルを URL で開かれるおそれもあります。
- Laravel 一式を公開ディレクトリの外に置く形では、`storage/` は URL から届かないので、`.htaccess` の閲覧の保護は要りません。ただし `storage/app/public/` は `public/storage` から公開されるので、ここには書き出しません。
- 置き換えられるものは、フレームワークのコーナーに作り直します。これは、作り直すまでの間も守りを掛けておくための仕組みです。

## 新しいプロジェクトの入口

`public/index.php` は、見張りの後、Composer を読む前に `PublicFiles::serve()` を呼び、最後は Laravel の標準の `$app->handleRequest(Request::capture());` にします（見本のサイトのものを写します）。`public/.htaccess` は、`.html`・`.htm`・`.shtml`・`.php` とディレクトリの URL も `index.php` に回す決まりにします（見本のサイトのものを写します）。

```php
// 公開ディレクトリに実在するHTMLと古いPHPを、Laravelを起動せずに返す（Neobit\Core\Http\PublicFiles）。
// 古いPHPは、グローバルの場所で動かす
if (is_file($neobitPublicFiles = __DIR__.'/../vendor/neobit/core/src/Http/PublicFiles.php')) {
    require $neobitPublicFiles;
    $neobitPublicScript = PublicFiles::serve(__DIR__, dirname(__DIR__));
    if ($neobitPublicScript !== null) {
        require $neobitPublicScript;

        return;
    }
}
```

`serve()` の2つめの引数は、Laravel の本体のディレクトリです。本体を公開ディレクトリの中に置くサーバーでは、`__DIR__.'/app/system'` にします（[security.md](security.md)）。

---

[利用ガイドへ戻る](../guide.md)
