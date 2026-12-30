[利用ガイド](../guide.md) ＞ サーバーへの設置と更新

# サーバーへの設置と更新

## サーバーへ送った後に実行するコマンド

ファイルをサーバーへ送った後、サイトのディレクトリで、上から順に要るものだけを実行します。実行するのは、デプロイ用のユーザーです。開発サーバーでは devapp で、root になる必要はありません。

| 順 | コマンド | 要るとき |
|---|---|---|
| 1 | `composer install --no-dev --optimize-autoloader` | `composer.json`・`composer.lock` を変えたとき |
| 2 | `php artisan migrate` | マイグレーションを足したとき |
| 3 | `php artisan config:cache` | 毎回。`.env` か `config/` を変えたときは必ず |
| 4 | `php artisan view:cache` | apache が書けない環境では毎回 |
| 5 | `php artisan neobit:gatekeeper --export` | 毎回。入口の見張りの状態と画面を、今の設定で書き出し直す（[ip-block.md](ip-block.md)） |

- **`config:cache` は必須です**。サーバーでは、PHP-FPM を apache で動かし、`.env` は apache から読めないようにしています。`config:cache` は `.env` の値を取り込んだ `bootstrap/cache/config.php` を作り、Laravel はそれだけを読むようになるので、apache が `.env` を読めなくても画面も cron も動きます。
- **composer のコマンドの後は、`config:cache` をやり直します**。`composer install`・`composer dump-autoload`・`composer update` は、Laravel の決まり（`post-autoload-dump`）で `bootstrap/cache/config.php` を消します。やり直さないと、下の `config:clear` と同じく DB が SQLite になって止まります。
- **`config:clear` は実行しません**。`bootstrap/cache/config.php` が消えて設定の出どころが無くなり、DB が既定の SQLite になって、画面も cron（[scheduler.md](scheduler.md)）も動かなくなります。
- `.env` を変えただけでは効きません。`config:cache` をやり直したときに効きます。
- `bootstrap/cache/` は、apache が読めて書けない状態にしています。ディレクトリに setgid と既定の ACL（`default:user:apache:r-x`）を付けてあるので、中に作ったファイルは誰が作っても apache が読めます。作った後に権限を直す必要はありません。`ls -l` では 660 に見えますが、末尾の `+` が ACL の印で、中身は `getfacl` で確かめます。
- 画面が「The bootstrap/cache directory must be present and writable」のエラーで止まったときは、中のファイルが古くなっています。apache は書けないので自分では作り直せません。`php artisan config:cache` をやり直します。
- `storage/` の下は、全部を apache が書けるようにします。ログ、エラーの通知の間引きの記録（`storage/framework/cache/data`）、PDF の作業用（`storage/framework/mpdf`）、アップロードしたファイルと一時ファイル（`storage/app`）を置くためです。**コードとして動くものは `storage/` に置きません**。
- **コンパイル済みの画面は `bootstrap/cache/views` に置きます**（`config/view.php`）。PHP としてそのまま動くので、apache は読むだけにします。書けると、侵入されたときに裏口を埋められ、改ざん監視の cron（devapp）にも動かされます。
- **`view:cache` を忘れると、直した画面がエラーになります**（`.env` の `VIEW_CHECK_CACHE_TIMESTAMPS` が `true` のとき。サーバーでは `false` にし、cron の `neobit:rebuild` に作り直させます）。元のファイルのほうが新しいと、apache が作り直そうとして、書けずに止まります（`tempnam(): file created in the system's temporary directory`・`touch(): Utime failed` など）。知らせのメールも同じ理由で止まります。メールのテンプレートはファイルに書かず、メモリの上で展開するので、`view:cache` の対象ではありません。
- `APP_DEBUG=true` のときの Laravel のエラーの詳細の画面は、コンパイルできないので、簡単なエラーの表示になります。
- devapp が `storage/` の下に作ったファイル（artisan を実行したときのログなど）も、既定の ACL（`default:user:apache:rwx`）で apache が書けます。作った後に権限を直す必要はありません。
- 設定が効いているかは、画面を開いて確かめます。sudo を使えるときは `sudo -u apache php artisan config:show database.default` でも確かめられ、`mariadb` と出れば apache が読めています。devapp で同じコマンドを実行しても、devapp は `.env` を読めるので確かめになりません。
- 手元の開発環境は `.env` を直接読むので、`config:cache` は要りません。
- フレームワークを更新して、見本のサイトの `public/index.php`・`public/.htaccess` が変わったときは、それも案件のサーバーへ写します（[ip-block.md](ip-block.md)の入口の見張り、[public-files.md](public-files.md)）。
- **JS・CSS はビルドしません**。フレームワークのものは `public/vendor/pkg/` に、サイトのものは公開ディレクトリに置いたまま送ります（[blade.md](blade.md) の「フレームワークの JS・CSS」）。サーバーに Node は要りません。
- WordPress を置くサイトは、`php artisan neobit:gatekeeper` で `WordPress の保護機能：` の行も確かめます（[wordpress.md](wordpress.md)）。`prepend` の段は、Laravel のページ（管理画面など）を1回開いてから確かめます。WordPress のページは Laravel を通らないので、確かめになりません。
- **改ざん監視を使っているサイトは、ファイルを送るときに鍵のファイル（既定は `.version`）も、中身を変えて送ります**（[file-watch.md](file-watch.md)）。送り忘れると、更新したファイルが改ざんとして知らされます。

## フレームワークを更新するとき

フレームワークの更新（`composer update`）は、手元か開発サーバーで行います。`composer.json` の `post-update-cmd` から `php artisan neobit:publish` が動き、設定の見本・メールのテンプレート・フレームワークの JS と CSS（`public/vendor/pkg/`）の変更を取り込みます。設定の見本とメールのテンプレートは、手を入れたファイルには、新しいものが `〜.pkgnew` で置かれます（[settings.md](settings.md) の「見本を写す・更新を取り込む」）。見比べて直したものを、本番へ送ります。

| | 更新する場所（手元か開発サーバー） | 本番サーバー |
|---|---|---|
| `composer update` | 実行する | しない |
| `neobit:publish` | `composer update` から自動で動く | しない（`composer install` では動かない） |
| `.pkgnew` の見比べと直し | する | しない。直したものを送る |
| 上の「サーバーへ送った後に実行するコマンド」 | 開発サーバーなら、表のとおり | 表のとおり。`composer install` と `config:cache` も |
| `.version` の更新 | 開発サーバーなら、最後に1回 | 最後に1回 |

開発サーバーの上で更新するときは、次のことに気を付けます。

- **apache ではなく、`dev` グループの自分の利用者で実行します**。コードを書けるのはこの利用者だけです。
- **`.pkgnew` を見比べて直し終えてから、最後に `touch .version` を1回実行します**。`composer update` と `neobit:publish` は、`vendor/`・`config/`・`resources/mail-templates/`・`public/vendor/pkg/`・`neobit-publish.json` を書き換えます。途中で `.version` を更新すると、その15分後より後に直したファイルが改ざんとして知らされます（[file-watch.md](file-watch.md)）。
- **直したファイルは git に入れ、手元にも戻します**。戻さないと、次に手元から送ったときに、手元の古いファイルでサーバーの直しを上書きします。サーバーが git の作業コピーなら、そこでコミットするのがいちばん確かです。
- 上の表の `config:cache` は、composer の後なので必ずやり直します。メールのテンプレートは `view:cache` の対象ではないので、テンプレートが変わっても作り直しは要りません。

## 画面のコンパイルと、apache が書けるか

コンパイル済みの画面の置き場所（`bootstrap/cache/views`）に、画面を出す PHP（apache）が書けるかで、設定が変わります。Laravel は、画面を出すたびに元の Blade がコンパイル済みのファイルより新しいかを確かめ、新しければその場でコンパイルし直すためです。

| | apache が書ける環境 | apache が書けない環境（この手順のサーバー） |
|---|---|---|
| 例 | 手元の開発環境、PHP がファイルの持ち主で動くレンタルサーバー | 上の権限の形にした VPS |
| `view:cache` | 要らない。画面を開いたときにコンパイルし直す | 要る。送った後に流すか、cron の `neobit:rebuild` に任せる |
| `.env` の `VIEW_CHECK_CACHE_TIMESTAMPS` | `true`（既定） | `false`。書いたら `config:cache` をやり直す |
| cron の `neobit:rebuild` | 要らない | 設定する（下の「画面の作り直し」） |

- 書けない環境で `true` のままにすると、Blade を送った直後に画面を開いたときに、コンパイルし直そうとして書けずにエラーになります。`false` にすると確かめをやめ、作り直すまでの間は前の画面を出します。

## 画面の作り直し（neobit:rebuild）

Blade だけを差し替えるとき（デザイナーの直しなど）は、シェルで `view:cache` を流さずに済みます。コードを更新する利用者（開発サーバーでは devapp）の cron が、毎分、元のファイルの変化を見つけて作り直します。コンパイル済みの画面を書くのはその利用者だけで、apache には書かせません。公開ディレクトリの CSS・JS は、もともとビルドしないので、作り直しを待たずに効きます。

cron を使わなくても、シェルで `php artisan neobit:rebuild` を流せば、`view:cache` を流さずに済みます（初めての1回を除く）。

### デザイナーの手順

1. Blade、公開ディレクトリのサイトの CSS・JS と、鍵のファイル（既定は `.version`）を一緒に送って上書きする
2. Blade を送ったときは、1分ほど待つ。サイトの CSS・JS は、送ったときから効く

- 鍵のファイルを送れば、作り直したファイルも含めて通常の更新として取り込まれるので、改ざん監視の知らせは来ません（[file-watch.md](file-watch.md)）。
- 鍵のファイルを送り忘れたときは、管理画面の「改ざん監視」で「承認する」を押します。

### サーバーの設定（1回だけ。サーバーを管理する人）

- `/etc/cron.d/` に、次の1行を足します。コードを更新する利用者（開発サーバーでは devapp）で動かします。

  ```
  *   * * * * devapp cd /var/www/memsys_dev && /usr/bin/php artisan neobit:rebuild > /dev/null
  ```

- `.env` に `VIEW_CHECK_CACHE_TIMESTAMPS=false` を書き、`config:cache` をやり直します。
- `sudo bash set_permissions.sh` で、devapp が `bootstrap/cache`・`bootstrap/cache/views` に書けることと、作業のグループが `bootstrap/cache/views` に書けることを確かめます。

### 動き（`Neobit\Core\Operations\ViewRebuilder`）

- 登録された画面の場所の全部（`resources/views`・フレームワークの `neobit::` の画面）について、ファイルの一覧（パス・大きさ・日時）のしるしを、前に作り直したときのしるし（`bootstrap/cache/rebuild.json`）と比べます。足した・直した・消した・名前を変えた、のどれでも作り直します。
- `bootstrap/cache/views_next` に全部をコンパイルしてから `bootstrap/cache/views` と入れ替えます。作っている間も、前の画面が出ます。元のファイルが無くなった画面のコンパイル済みファイルは、新しい置き場所に作られないので残りません。
- **`view:cache` を毎分流す形にはしません**。`view:cache` は、変わっていなくても全部を消してから作り直すので、作り直している間に開いた画面がエラーになるためです。
- **失敗したときは、前のものを残します**。失敗はエラーのログに書くので、エラーの通知のメールで届きます（[error-notify.md](error-notify.md)）。元のファイルがまた変わるまでは作り直さないので、直して送り直します。
- 初めて動いたときは、作り直さずにしるしだけを記録します。
- 手で流したときは、結果を `INFO` の1行で出します（例：`画面を作り直しました。（85ファイル、1.2秒）`）。何も変わっていなければ、そう出します。cron では表示を `> /dev/null` で捨てるので、メールは届きません。
- 元のファイルが変わっていなくても作り直したいときは、`php artisan neobit:rebuild --force` を流します。`view:clear` でコンパイル済みの画面を消した後も、元のファイルは変わっていないので、`--force` を付けます。
- 作り直した `bootstrap/cache/views` は、`set_permissions.sh` と同じ権限（`2770`）にします。作業のグループの各自の利用者も、`view:cache` を流せます。
- ファイルを消すときは、使っているところ（`@include`・コントローラー）も一緒に直します。残っていると、作り直した後にその画面がエラーになります。
- cron の無いサーバー（`CRON_ENABLED=false`）では動きません。上の「サーバーへ送った後に実行するコマンド」の `view:cache` を流します。

## サーバーの権限（set_permissions.sh）

サーバーのファイルの持ち主・グループ・権限・setgid・ACL は、プロジェクトの直下の `set_permissions.sh` でそろえます。サーバーへ最初に置いたときと、権限が崩れたとき（画面が書き込みのエラーで止まったときなど）に、プロジェクトのルートで root で実行します。何度流しても同じ形になります。

```bash
sudo bash set_permissions.sh            # 実行するコマンドと、今の確かめの結果を並べるだけ
sudo bash set_permissions.sh --apply    # 実際に変える
```

| 場所 | 持ち主 | 作業のグループ | Web の利用者（apache） | その他の人 |
|---|---|---|---|---|
| 全体（コード・`vendor` など） | `devapp:dev` | 読み書き可能 | 読むだけ | なし |
| `bootstrap/cache/` | `devapp:dev` | 読み書き可能 | 読むだけ（設定のキャッシュ、コンパイル済みの画面、改ざん監視の記録を、Web の側から書き換えられないようにする） | なし |
| `storage/` の下 | `apache:dev` | 読み書き可能 | 読み書き可能 | なし |
| `set_permissions.writable` に書いたディレクトリ | `apache:dev` | 読み書き可能 | 読み書き可能 | なし |
| `.env` と、`.env.` で始まる控え（`.env.example`・`.env.unused` を除く） | `devapp:dev` | 読み書き可能 | 読めない（よく知られたファイル名で、攻撃の的になりやすいため） | なし |

- ディレクトリは全部、setgid と既定の ACL を付けます。中に新しく作ったファイルも、誰が作っても同じ形になります。
- apache が書ける場所は、侵入されたときに書き換えられる場所です。`storage/` のほかに書かせる場所は、要るものだけにします。公開ディレクトリの中の場所は、書き込まれたファイルを URL で開かれるので、改ざん監視の見方（[file-watch.md](file-watch.md)）も合わせて決めます。
- **`storage/` のほかに apache が書き込むディレクトリ**は、プロジェクトの直下の `set_permissions.writable` に書いてから、`sudo bash set_permissions.sh --apply` を実行します。`set_permissions.writable` には、プロジェクトの直下からのパスを1行に1つ書きます（WordPress のアップロードの置き場所など。[wordpress.md](wordpress.md)）。`storage/` と同じ形にそろえ、無ければ作ります。`#` で始まる行と空の行は読み飛ばします。プロジェクトの外を変えないよう、`/` で始まるパス・`..` を含むパス・シンボリックリンクがあれば、何も変えずに止まります。案件ごとの一覧なので、`set_permissions.sh` とは別のファイルにしています。フレームワークを更新して `set_permissions.sh` を差し替えても、一覧は残ります。
- 利用者の名前は `--owner`（持ち主）・`--group`（作業のグループ）・`--web-user`（Web の利用者）で変えられます。省けば `devapp`・`dev`・`apache` です。
- **PHP-FPM を Apache と別の利用者で動かすサーバーでは、`--static-user apache` を付けます**。付けないと、Apache が公開ディレクトリを開けず、全部のページが 403 になります。
    - 例：`sudo bash set_permissions.sh --web-user mysite_php --static-user apache`
    - `--web-user` は PHP を動かす利用者、`--static-user` は JS・CSS・画像などの公開ファイルを返す利用者です。省けば同じ利用者とみなします。
    - `--static-user` の利用者が読めるのは、`public/`・`storage/app/public/`・`storage/app/basic_auth/` だけです。そこまでの途中のディレクトリは、通り抜けるだけにします。`basic_auth` を読めないと、ベーシック認証が掛からないまま開いてしまうので、これも読ませます。
    - 最後に、`--static-user` の利用者の権限でも、この3つを読めることと、`.env`・`bootstrap/cache`・`storage/logs`・`storage/app/private` を読めないこと、`public`・`storage/app/basic_auth` に書けないことを試して並べます。
- 次のときは、何も変えずに止まります：root でない、`artisan` が無い、利用者やグループが無い、`setfacl` が無い、SELinux が `Disabled` でない（このサーバーでは最初に Disabled にしているので、設定の漏れとして止める）。
- 次のときは、警告だけを出します：Web の利用者が作業のグループに入っている（グループで書けるコードを Web の側から書き換えられる）、PHP-FPM のプールが Web の利用者で動いていない。
- PHP-FPM のプールは、`/etc/php-fpm.d/` の設定の `user` で確かめます。`pm = ondemand` では暇な間ワーカーが止まっていて、プロセスからは分からないためです。ディレクトリと同じ名前のプール（`[memsys_dev]` か `memsys_dev.conf`）を、このサイトのプールとみなします。そのプールを、ディレクトリと同じ名前にしておきます。違う名前にするときは、`--pool` でプールの名前を渡します。
- 最後に、Web の利用者の権限で、`.env` を読めない・`bootstrap/cache`・`bootstrap/cache/views` に書けない・`storage/logs` に書ける・`public/index.php` を読める・`app/` に書けない・`set_permissions.writable` に書いたディレクトリに書ける、を試して並べます。続けて、持ち主が `bootstrap/cache`・`bootstrap/cache/views` に書けることと、作業のグループが `bootstrap/cache/views` に書けること（ACL の mask も含めて）を並べます。
- **改ざん監視を使っているサイトでは、`--apply` の前に `php artisan neobit:file-watch` を流し、「改ざんの疑い」と「判断待ち」が0件であることを確かめます**。`set_permissions.sh` が使う `chown`・`chmod`・`setfacl` は、中身を変えなくても全部のファイルの ctime を新しくします。そのため、`set_permissions.sh` を流すと鍵のファイル（`.version`）の ctime も新しくなり、改ざん監視から見ると `.version` を送ったのと同じになり、流した時刻の15分後より前に変わったファイルは、知らせ中のものも含めて全部、通常の更新として取り込まれてしまいます（[file-watch.md](file-watch.md)）。改ざんがあっても知らせずに取り込まれるので、実行する前に、改ざんが無いことを確かめておく必要があります。ほかのファイルは中身が同じなので、知らせません。
- PHP-FPM のプールは、1つのサーバーに1つのサイトなら apache のままでかまいません。同じサーバーに複数のサイトを置くときは、サイトごとにプールの利用者を分けると、1つのサイトから侵入されても、ほかのサイトのファイルを読まれません。そのときは `--web-user` にそのサイトのプールの利用者を、`--static-user` に `apache` を渡します。

---

[利用ガイドへ戻る](../guide.md)
