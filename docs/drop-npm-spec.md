# 仕様メモ：npm と Vite をやめ、JS・CSS をビルドせずに使う（drop-npm）

- 実装プロンプト：`docs/prompt/drop-npm.md`（git で管理しない）
- 実装完了日：2026-12-23
- 計画書の段階4-16

## A. 概要

**目的・解決する課題**

- レガシーなシステムから移るときに、作業の手順をできるだけ増やさない
- 頼るパッケージを減らす。パッケージが増えるほど、セキュリティの面で気にするものと、アップデートの回数が増えるため
- npm が受け持っていたのは、ビルドの道具（`vite`・`laravel-vite-plugin`。下に連なるものを含めると `package-lock.json` に87件）と、画面で使う3つの部品（`sortablejs`・`suneditor`・`@laravel/passkeys`）だけだった。ハッシュ付きの名前でキャッシュを切り替える役目は、`asset_ts()` で代わりが利く

**変えたこと**

- フレームワークの JS・CSS は、`neobit:publish` が `public/vendor/pkg/` へ写し、画面は `<link>`・`<script type="module">` と `asset_ts()` で読み込む。`@vite` は使わない
- npm の3つの部品は、Bootstrap と同じく CDN から SRI 付きで読み込む。パスキーは `@laravel/passkeys` をやめ、その中で使っていた `@simplewebauthn/browser` を直に読み込む
- `neobit:rebuild` は画面（Blade）の作り直しだけにした。クラスは `AssetRebuilder` から `ViewRebuilder` にした
- サーバーにも手元にも Node が要らなくなった

## B. 実装仕様

**フレームワークの JS・CSS の写し（`PackagePublisher`）**

- `resources/js`・`resources/css` の直下のファイルを、公開ディレクトリの `vendor/pkg/js`・`vendor/pkg/css` へ写す。置き場所の名前は定数 `PackagePublisher::ASSET_DIR`（`vendor/pkg`）
- 案件は手を入れない前提で、中身が違えば毎回上書きする。`.pkgnew` は作らず、`neobit-publish.json` にも記録しない。フレームワークから無くなったファイルは、写しも消す（結果の種類 `REMOVED`）
- 中身が同じファイルは書き直さない。改ざん監視に、変わっていないファイルを更新として拾わせないため。比べるときは改行をそろえる
- 写すときにコメントを落とす（`PackagePublisher::publicAssetContents()`）。公開ディレクトリのファイルはブラウザから見え、コメントにはフレームワークのクラス名や作りの説明があるため。比べるのも、落とした後の中身
  - CSS：`/* */` を全部落とし、行の後ろの空白も落とす
  - JS：構文を読まずに済むよう、行の頭からのコメント（`//` の行と、`/*` で始まる行から `*/` で終わる行まで）だけを落とす。フレームワークの JS のコメントは行を分けて書く決まりにし、コードの後ろのコメントはテストで見つける
  - 落としたところに残る空の行は、続くものを1行にまとめる
- 公開ディレクトリはコンストラクターの3つ目の引数で渡す。`neobit:publish` は `public_path()` を渡す。省くと案件の直下の `public`
- `composer update` の `post-update-cmd` で動くので、フレームワークを更新すれば写しも新しくなる。memsys では `vendor/neobit/core` がリンクなので、フレームワークの JS・CSS を直したら手で流す

**画面の読み込み**

```blade
<link href="{{ asset_ts('vendor/pkg/css/global.css') }}" rel="stylesheet">
<script type="module" src="{{ asset_ts('vendor/pkg/js/global.js') }}"></script>
```

- スクリプトは `type="module"` のまま。ファイルごとに変数が分かれ、画面を読み終えてから動く。Vite で読み込んでいたときと同じ動き
- CDN の部品は、それを使うフレームワークのスクリプトより前に、ふつうの `<script>` で読み込む

| 部品 | 版 | CDN のファイル | できるもの |
|---|---|---|---|
| SortableJS | 1.15.7 | `Sortable.min.js` | `window.Sortable` |
| SunEditor | 3.3.3 | `dist/suneditor.min.js`・`dist/suneditor.min.css`・`src/langs/ja.js`。表示の画面は `dist/suneditor-contents.min.css` | `window.SUNEDITOR`・`window.SUNEDITOR_LANG.ja` |
| @simplewebauthn/browser | 13.3.0 | `dist/bundle/index.umd.min.js` | `window.SimpleWebAuthnBrowser` |

**スクリプトの変更**

- `upload_request.js` を消し、`postUploadFile()` を `global.js` に移して `window.postUploadFile` にした。`ajax_upload.js`・`wysiwyg_suneditor.js`・`wysiwyg_summernote.js` はそれを呼ぶ
- `wysiwyg_suneditor.js`：機能は `window.SUNEDITOR.plugins` から選び、`window.SUNEDITOR.create()` で作る。日本語は `window.SUNEDITOR_LANG.ja`
- `wysiwyg_suneditor_content.css`：npm のパスを読む `@import` を消した。本文の見た目は CDN の `suneditor-contents.min.css` が受け持つ
- `code_editor.js`：`window.Sortable` を使う
- `admin_layout.js`：localStorage のキーを `nb.admin.sidebar`・`nb.admin.theme`・`nb.admin.fontSize` にした（前は `neobit.admin.*`）。CSS のクラス（`nb-`）・data 属性（`data-nb-`）と同じ頭。管理画面のレイアウトが画面を出す前に読む2か所も同じ。スタッフが選んだ表示は、1回だけ元に戻る
- `passkeys.js`：オプションの受け取り（GET、`{ options }`）、結果の送信（POST、JSON、`X-CSRF-TOKEN`）、失敗の返事の文言の取り出し、エラーの振り分け（`ERROR_INVALID_DOMAIN`・`NotAllowedError`・`NotSupportedError`・`InvalidStateError`）を書いた。`@laravel/passkeys` がしていたことと同じ
- 見本のサイトの `resources/js/contact_form.js` は `public/js/contact_form.js` に移した。`resources/js/sortable.js` は、CDN の SortableJS が `window.Sortable` を作るので消した

**画面の作り直し（`ViewRebuilder`・`neobit:rebuild`）**

- JS・CSS の作り直し（`npm run build`・`public/build` の入れ替え）と、`package.json` の変化の知らせを外した。画面の作り直しの動きは前のまま
- `run()` の引数は `$force` だけ。返す1件は `kind`・`ok`・`message`
- 設定の節 `rebuild`（`npm` の1つだけ）と `.env` の `REBUILD_NPM` を消した

**消したもの**

- `package.json`・`package-lock.json`・`vite.config.js`・`resources/js/`
- `composer.json` の `setup` の npm の2行と、`dev` のスクリプト（`php artisan dev` は Node で動くため）
- `public/.htaccess` の、Vite の一覧（`/build/manifest.json`）を止める決まり
- `.gitignore` の `node_modules`・`public/build*`・`public/hot`

**ほかに直したもの**

- `PublicFiles`：Laravel を通さずに返さないディレクトリを `storage`・`vendor` にした（前は `storage`・`build`）
- `set_permissions.sh`：apache が `public` に書けないこと、devapp が `bootstrap/cache` に書けることを確かめる。`public/build`・`node_modules` の確かめは消した
- `check_latest.sh`：消したファイルが残っていないこと（`node_modules`・`public/build` を含む）と、新しい読み込みの形を確かめる
- 利用ガイド（blade.md の「フレームワークの JS・CSS」を新しく書き、deploy.md・upload.md・security.md ほか）と、プロジェクトの文書（Laravel 標準との違い・依存の一覧・外からの確かめの手順ほか）

## C. 前提・依存

- `asset_ts()`（`docs/asset-ts-spec.md`）
- CDN（jsDelivr）が動いていること。止まると、その部品を使う画面が動かない。Bootstrap・summernote と同じ
- サーバーへは、`public/vendor/pkg/` を含めてファイルを送る。サーバーでは何も作らない

## D. 設計判断とトレードオフ

| 判断 | 選んだもの | 選ばなかったもの・理由 |
|---|---|---|
| フレームワークの JS・CSS の届け方 | `neobit:publish` が公開ディレクトリへ写す | 公開ディレクトリから `vendor/` へリンクを張る：Blade の元のファイルまで外から見えてしまう。ルートで返す：毎回 Laravel を起動する |
| 置き場所の名前 | `vendor/pkg` | `vendor/neobit`：URL にフレームワークの名前が出る。`vendor/nbt`：略してもフレームワークの名前とつながって見える |
| 案件が手を入れたとき | 上書きする。直したいものは `public/js/` に写して使う | 設定の見本と同じ `.pkgnew`：写しが古いままになり、写し忘れを確かめるテストとも合わない |
| npm の部品 | CDN から SRI 付きで | 手元に写して置く：版を上げるたびにファイルを差し替える手間が増える。Bootstrap と同じ形にそろえた |
| パスキー | `@simplewebauthn/browser` を直に使い、送受信を `passkeys.js` に書く | ブラウザに元からある WebAuthn だけで書く：古めの Safari で使えない関数がある |
| スクリプトどうしの受け渡し | `window` に置く | `import`：読み込まれる側に `?ts=` が付かず、差し替えが効かないことがある |
| `neobit:rebuild` | 残し、画面だけにする | `view:cache` を cron で毎分：変わっていなくても全部を消してから作り直すので、その間に開いた画面がエラーになる。中身の変わらない画面の `touch()` が、持ち主の違うファイルで失敗する |
| SunEditor の大きさ | 全部入りの版（約800KB）を読み込む | 必要な機能だけをまとめる：ビルドが要る。読み込むのは管理画面の固定ページの編集だけ |

| 公開する JS・CSS のコメント | 写すときに落とす。JS は行の頭からのコメントだけ | 圧縮（minify）の部品を使う：パッケージが増える。文字列や正規表現の中まで見分ける仕組みを書く：手間に見合わず、間違えると JS が壊れる。コメントから名前を消して書く：書くたびに気を付けることになる |

- 圧縮（minify）はしない。フレームワークの JS・CSS は合わせて100KB ほどで、手間に見合わない

## E. 課題・懸念点

| 重さ | 中身 |
|---|---|
| 中 | npm audit の知らせが来なくなった。CDN の部品の版は、`docs/laravel-dependency.md` の一覧で人が見比べる |
| 中 | フレームワークの JS・CSS を直したのに `neobit:publish` を流し忘れると、画面は古いまま動く。テスト（`PublishedAssetsTest`）で気付く |
| 低 | コーダーが `asset_ts()` を使わずに `/vendor/pkg/…` と直に書いても、気付く仕組みは無い。差し替えた後にブラウザが古いものを使うことがある |
| 低 | 公開する JS の行番号が元のファイルとずれるので、ブラウザのエラーから元の行を探しにくい |
| 低 | 見本のサイトの JS（`public/js/contact_form.js`）とデザイナーが置く CSS・JS は、写さずにそのまま公開するので、コメントもそのまま見える |

## F. セキュリティ・権限・データ整合性の注意

- CDN の部品には、どれも `integrity`（SHA-384）を付けた。CDN の中身が書き換えられたら、ブラウザは読み込まない。値は、手元の npm のパッケージのファイルから求め、CDN が返すものと同じであることを確かめた
- `public/vendor/pkg/` は公開ディレクトリの下なので、改ざん監視が見張る。フレームワークを更新して送るときは、鍵のファイル（`.version`）も一緒に送る
- apache は `public/` に書けない形のまま（`set_permissions.sh` が確かめる）
- `public/vendor/` の下は、`PublicFiles` が Laravel を通さずに返さない。JS・CSS だけの置き場所で、ページを探さないため

## G. テスト状況

- `PackagePublishTest`（4件を足した）：JS・CSS を写すこと、中身が同じなら書き直さないこと、手を入れた写しも上書きして `.pkgnew` を作らないこと、無くなったファイルの写しを消すこと、渡した公開ディレクトリへ写すこと
- `PublishedAssetsTest`（新規）：`public/vendor/pkg/` が、フレームワークの `resources/js`・`css` と同じ名前で、コメントを落とした中身であること。写しに `neobit` の名前とコメントが残っていないこと
- `PackagePublishTest`（コメントを落とすときに2件を足した）：CSS のコメントを全部落とすこと、JS の行の頭からのコメントを落とし、文字列の中の `//`・`/*` を残すこと、落とした後の中身が同じなら書き直さないこと
- `RebuildTest`：画面の作り直しだけにした。失敗のテストは、仮のディレクトリの場所にファイルを置いて失敗させる形にし、Windows でも飛ばさずに動くようにした
- `CommonCssTest`・`PublicFilesTest`（2つ）・`ErrorPagesTest`：新しい読み込みの形と、`vendor` の除外に合わせた
- 全体：625件のうち624件が通った。1件は前から飛ばしているもの。Pint と `check_latest.sh` も通った
- 手元のブラウザで確かめたこと
  - 訪問者のログイン・お問い合わせ・固定ページ、管理画面のダッシュボード・固定ページの登録・ニュースの登録・カテゴリー・コード表・IP ブロック・リダイレクト・会員で、JS・CSS が全部200で読み込まれること
  - パスキーのボタンが出ること、オプションが今までと同じ形で返ること
  - お問い合わせの郵便番号の整形と、ファイルの添付の送信（`window.postUploadFile()`）
  - SunEditor が日本語のツールバーで出ること、summernote が出ること、SortableJS が読み込まれること、コンソールにエラーが無いこと
  - 固定ページの表示で、本文の見た目の CSS が効くこと
- 確かめていないこと：パスキーの登録とログインそのもの（端末の画面が開くため）、SunEditor と summernote での画像の挿入、並べ替えのドラッグ

## H. 今後の改善提案・TODO

- サーバーで、`node_modules`・`public/build`・`package.json`・`package-lock.json`・`vite.config.js` を人が消す。`.env` に `REBUILD_NPM` があれば消す
- CDN の部品の版を、定期的に見直す手順（いつ・誰が）を決める
- コーダーが `/vendor/pkg/…` や `/css/…` を `asset_ts()` を使わずに書いたときに気付けるよう、画面のファイルを調べるテストを足すか
