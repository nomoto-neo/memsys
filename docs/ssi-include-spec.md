# 仕様メモ：公開ディレクトリの HTML の SSI の #include を展開して返す（ssi-include）

- 実装プロンプト：`docs/prompt/ssi-include.md`（git で管理しない）
- 元にした形：`docs/public-files-direct-spec.md`（公開ディレクトリの HTML と古い PHP を、Laravel を起動せずに返す形）
- 実装完了日：2026-12-24

## A. 概要

**目的・解決する課題**

- 古いサイトの `.html` には、共通のヘッダー・フッターを `<!--#include virtual="…" -->` で読み込むものがある。`PublicFiles` は中身をそのまま返していたので、命令はコメントのまま届き、共通の部分が出なかった
- `.shtml` は返す拡張子に無く、Laravel に回って 404 になっていた

**やったこと**

- `PublicFiles` が HTML を返す前に、`#include`（`virtual`・`file`）を PHP で展開する。常に行い、設定で切り替えない
- 読み込めるのは静的なファイル（`html`・`htm`・`shtml`・`inc`・`txt`）だけ。`.php` などは動かさず、中身も読み込まない
- `.shtml` も返す。ディレクトリの index に `index.shtml` を足し、`public/.htaccess` で `.shtml` も `index.php` に回す
- `Last-Modified` と 304 を、ページと読み込んだファイルのうち一番新しい更新の日時で判断する

| 範囲 | 変えたもの |
|---|---|
| フレームワーク | `src/Http/PublicFiles.php`。利用ガイド（guide.md・public-files.md） |
| memsys | `public/.htaccess`・`check_latest.sh`・テスト（下の G）・`docs/new-project-files.md`・`docs/public-files-direct-spec.md`・`docs/project-overview.md` |

## B. 実装仕様

**命令の書き方**

- `<!--#include` の後に空白、属性、`-->`。`#` の後の空白は問わない（Apache と同じ）。`<!-- #include`（`<!--` と `#` の間に空白）は命令として扱わない（Apache と同じ）
- 属性は `virtual` と `file`。大文字・小文字は問わない。値は `"`・`'` で囲むか、囲まずに書く
- 1つの命令に属性が2つ以上あれば、前から順に読み込む
- `virtual`・`file` の無い命令（`<!--#include -->` など）と、ほかの命令（`#echo`・`#config`・`#exec`・`#if` など）は、書かれたまま残す

**読み込む先**

| 書き方 | 読む場所 |
|---|---|
| `virtual="/inc/header.html"` | 公開ディレクトリからの URL のパス |
| `virtual="side.html"`・`virtual="../inc/side.html"` | 命令を書いたファイルの URL のディレクトリから。`.` と `..` は URL のパスとして解き、公開ディレクトリより上に出れば失敗 |
| `virtual` の `?` から後ろ | 捨てる |
| `virtual` の `%` の符号 | 戻してから探す |
| `file="parts/footer.inc"` | 命令を書いたファイルのディレクトリから。`/` で始まるものと `..` を含むものは失敗（Apache と同じ）。`%` の符号は戻さない |

- 命令を書いたファイルの URL は、公開ディレクトリからの実際のパスから作る。ディレクトリの URL（`/about/`）で開いたページも、`/about/index.html` として解く
- 読み込んだファイルの中の `#include` も展開する。中の相対の書き方は、読み込んだファイルの場所から解く（Apache と同じ）

**読み込めるもの**

- 拡張子が `INCLUDE_EXTENSIONS`（`html`・`htm`・`shtml`・`inc`・`txt`）のファイルだけ
- ページの探し方と同じ `locate()` を通す。`.` で始まる名前・`storage/`・`vendor/`・公開ディレクトリの外・シンボリックリンクで外へ出るもの・置き方 B の本体の中は読み込まない
- 管理画面の URL の下も読み込まない（`find()` と同じ判断を `isUnderAdmin()` に分けて共に使う）
- 入れ子は `MAX_INCLUDE_DEPTH`（10段）まで。今展開しているファイルの並びに同じファイルがあれば、輪として読み込まない

**読み込めなかったとき**

- 命令の場所に `[an error occurred while processing this directive]`（Apache の既定と同じ）を入れ、残りは続けて展開する
- PHP のエラーログに1行書く

```
SSI の #include を展開できません（/about/index.html の virtual="/inc/head.php"）。読み込めるのは html・htm・shtml・inc・txt のファイルだけです。
```

| なぜ | ログの後ろの文 |
|---|---|
| 拡張子 | 読み込めるのは html・htm・shtml・inc・txt のファイルだけです。 |
| 無い・返さない場所・ディレクトリ・公開ディレクトリより上 | ファイルが無いか、読み込めない場所です。 |
| `file` に `/` や `..` | file には、そのページのディレクトリより下の場所だけを書けます。 |
| 入れ子が深すぎる | 入れ子が10段を超えています。 |
| 輪 | 自分自身を読み込んでいます。 |

**`PublicFiles` のメソッド**

| メソッド | 役割 |
|---|---|
| `expandIncludes($file, $publicDir, $baseDir, $adminPath)` | 公開。`[展開した中身, 一番新しい更新の日時]`。命令が無ければ中身はそのまま |
| `isNotModified(int $modified, ?string $ifModifiedSince)` | ファイルのパスではなく、更新の日時を受け取る形にした |
| `expandFile()` | private。1つのファイルの命令を展開し、読み込んだファイルの中もたどる |
| `includeTarget()` | private。属性から、読み込むファイルの実際のパスか、読めない理由を返す |
| `isUnderAdmin()` | private。管理画面の URL か、その下か。`find()` と `includeTarget()` で使う |

- `serve()` の HTML の枝は、いつも `expandIncludes()` を通して `echo` する。命令が無いページは、中身に `<!--#` が無いのを見て、展開の処理に入らずに返す
- 文字コードは変えない。読み込むファイルは、ページと同じ文字コードで書かれている前提

## C. 前提・依存

- パッケージの追加・更新は無い
- Composer を読む前に動くので、Laravel の関数・クラスは使わない（今までどおり）
- `public/.htaccess` の `RewriteCond %{REQUEST_FILENAME} \.(s?html?|php)$ [NC,OR]` が `.shtml` を `index.php` に回す。案件の `.htaccess` も写し直す

## D. 設計判断とトレードオフ

| 判断 | 選んだもの | 選ばなかったもの |
|---|---|---|
| 展開するところ | `PublicFiles` が PHP で展開する | Apache の mod_include（`INCLUDES` のフィルター）：応答はすべて `index.php` を通るので Laravel の画面にも掛かり、会員が書いた文の `<!--#exec` が動くおそれがある。絞るには mod_filter と応答のヘッダーが要り、設定が込み入る |
| 対応する命令 | `#include` だけ | `#echo`・`#config`・`#flastmod`・`#if` など：使っているページが少なく、作りが大きくなる |
| 読み込めるもの | 拡張子で決めた静的なファイルだけ | `.php` も動かす：入口の中で別のスクリプトを動かす作りになり、グローバルの変数や `exit` の扱いが込み入る。ほかの拡張子も読む：設定やデータのファイルの中身を見せてしまうおそれがある |
| 読み込めない場所 | ページとして返さない場所と同じ | `#include` だけの決まりを別に作る：URL で開けないものが `#include` で見えてしまう |
| 展開の切り替え | 常に行う | 設定で入れたり切ったりする：命令が無いページの重さは変わらず、設定を増やす理由が無い |
| 更新の日時 | ページと読み込んだファイルのうち一番新しいもの | ページだけ：共通の部分を直しても 304 で古い表示が残る。`Last-Modified` を付けない：静的なページの 304 が無くなる |
| 304 の判断の前に展開する | 毎回展開してから比べる | 読み込む先の更新の日時だけを先に集める：たどる処理が2つになる。展開はファイルを数個読むだけで軽い |
| 命令を書いたファイルの URL | 公開ディレクトリからの実際のパスから作る | 要求の URL を渡す：ディレクトリの URL と index の名前で食い違い、入れ子では使えない。プロンプトの `expandIncludes()` の引数にあった `$uriPath` は、これで要らなくなった |
| 失敗の知らせ | Apache と同じ文を入れ、理由はエラーログ | 理由を画面に出す：外から作りが分かる |

## E. 課題・懸念点

| 重さ | 中身 |
|---|---|
| 中 | 開発サーバー（Apache・PHP-FPM）での `.shtml` の回し方と展開は、PHPUnit では確かめられない。組み込みのサーバーで同じ順の入口を動かして確かめた。開発サーバーでの確かめ（下の G）が要る |
| 中 | 案件の `public/.htaccess` を写し直さないと、`.shtml` は Apache がそのまま返す（見張りが掛からず、展開もされない） |
| 低 | 展開できない命令があるページは、開くたびに PHP のエラーログに書く。人が多いページだと、ログが増える |
| 低 | `#include` を書いたコメントの中身は見ない。`<!-- <!--#include … --> -->` のように、コメントの中に書いた命令も展開する（Apache と同じ） |
| 低 | 読み込むファイルとページの文字コードが違うと、ページの中で化ける。変えない決まりにして、利用ガイドに書いた |
| 低 | `virtual` の先が Laravel の画面（`/news/` など）でも読み込まない。実在する静的なファイルだけを読む |

## F. セキュリティ・権限・データ整合性の注意

- `.php` などは動かさず、中身も読み込まない。`.php` を読み込む命令は失敗にし、ソースを見せない
- 読み込めない場所は、ページとして返さない場所と同じ。`storage/`（アップロード）・`.` で始まる名前（`.env` など）・管理画面の URL の下・公開ディレクトリの外・本体の中は読み込まない
- `file` の `/` 始まりと `..` は断り、`virtual` の `..` は URL のパスとして解いて公開ディレクトリより上に出れば断る。解いた後も `locate()` が `realpath` で公開ディレクトリの中かを確かめる
- 入れ子の上限と輪の判断で、読み込みが止まらなくなるのを防ぐ
- 画面には理由を出さず、エラーログにだけ書く

## G. テスト状況

- `tests/Unit/PublicFilesTest.php`（10件）
    - `.shtml` を返すことと、`index.shtml` の順
    - `virtual` の絶対・相対・`..`・`?` 付き・`%` の符号・囲まない値、`file` の相対と `./`、属性の大文字、`#` の後の空白
    - 入れ子の展開と、入れ子の中の相対の解き方
    - 読み込めないもの（`.php`・ほかの拡張子・ディレクトリ・無いもの・`storage/`・`vendor/`・`.` で始まる名前・管理画面の下・公開ディレクトリの外・`file` の `/` と `..`）、読み込めない命令があっても残りは展開されること、ログの文
    - 輪と、10段を超える入れ子
    - ほかの命令が書かれたまま残ること
    - 更新の日時が、読み込んだファイルのうち一番新しいものになること
    - `isNotModified()` の新しい引数
    - エラーログは、展開を呼ぶ補助のメソッドの中で一時のファイルに向ける。PHPUnit 12 がテストの本体の前に書き出し先を差し替えるため
- `tests/Feature/PublicFilesTest.php`（7件）：組み込みのサーバーで、`/ssi/`（`index.shtml`）が展開されて返り、`.php` は動かないこと、`Last-Modified` が共通の部分の日時になること、304 と、共通の部分を直した後に中身を返すこと
- 全体：636件のうち634件が通り、2件は飛ばした（前からのもの）。Pint を流した。`check_latest.sh` を手元で流し、NG が無い

**開発サーバーでの確かめ**（実行はお願いする。`$B` はサイトの URL）

試しのファイルを公開ディレクトリに置く。

```
public/__ssi/index.shtml   <!--#include virtual="/__ssi/part.html" -->本文<!--#include virtual="/__ssi/x.php" -->
public/__ssi/part.html     <p>共通</p>
public/__ssi/x.php         <?php echo 'NG';
```

```bash
curl -s  $B/__ssi/              # <p>共通</p>本文[an error occurred while processing this directive]
curl -sI $B/__ssi/index.shtml   # 200・Content-Type: text/html（charset なし）・X-Frame-Options
```

- PHP-FPM のエラーログに「SSI の #include を展開できません（/__ssi/index.shtml の virtual="/__ssi/x.php"）。…」が出ること
- 終わったら `public/__ssi/` を消す

## H. 今後の改善提案・TODO

- `#echo`・`#flastmod` などを使うページが出てきたら、命令を足すかを決める
- 展開できない命令のログが多くなるようなら、同じページの同じ命令は一定の間だけ書かないようにする
