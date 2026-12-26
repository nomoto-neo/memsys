[利用ガイド](../guide.md) ＞ ベーシック認証

# ベーシック認証

**ファイル**：`packages/neobit/core/src/Security/BasicAuth.php`（冒頭のコメント）・`src/Http/Controllers/BasicAuthController.php`・`src/Models/BasicAuthUser.php`・`src/Console/BasicAuthRules.php`、画面は `packages/neobit/core/resources/views/admin/basic_auth/index.blade.php`　**実例**：管理画面の「セキュリティ」の「ベーシック認証」

運用する人が管理画面から、訪問者画面と管理画面のそれぞれに、ベーシック認証を掛けるかと、そのユーザーを別々に変えられます。`/docs` のような場所も、設定に書けば範囲として足せます。認証するのは Apache なので、Laravel を通らない `public` の下の HTML や画像にも掛かります。

- **仕組み**：管理画面で切り替えると、目印のファイル `storage/app/basic_auth/site.on`（訪問者画面）・`admin.on`（管理画面）を作る・消します。ユーザーを追加・削除すると、その範囲の `storage/app/basic_auth/site.htpasswd`・`admin.htpasswd` を書き直します（パスワードは bcrypt の `$2y$`）。足した範囲は、範囲の名前のファイル（`docs.on`・`docs.htpasswd`）になります。Apache の設定に組み込んだ決まりが、目印のファイルがあるときだけ認証を掛けます。`public/.htaccess` は変えません。
- **サーバーの設定**（最初の1回と、下の「組み込み直すとき」。サーバーを管理する人）：決まりは、設定からコマンドで書き出します。パスは実行したサーバーのものになるので、そのサーバーで実行します。

    ```bash
    php artisan neobit:basic-auth
    ```

    出力を HTTPS の VirtualHost に組み込み、`apachectl configtest` で確かめてから Apache を読み直します。コマンドは画面に出すだけで、Apache の設定には書きません。

    ```apache
    <Directory "/var/www/memsys/public">
        # 貼ってある範囲。管理画面が、貼り忘れを知らせるために読む
        SetEnv NEOBIT_BASIC_AUTH "site=up,mail/unsubscribe,.well-known,app/admin docs=docs admin=app/admin"

        # 資料ページ
        <If "-f '/var/www/memsys/storage/app/basic_auth/docs.on' && %{REQUEST_URI} =~ m#^/docs(/|$)#">
            AuthType Basic
            AuthName "Restricted-docs"
            AuthUserFile "/var/www/memsys/storage/app/basic_auth/docs.htpasswd"
            Require valid-user
        </If>
        # 訪問者画面・管理画面も、同じ形で続く
    </Directory>
    ```

    - **前に書いた決まりは消して、丸ごと置き換えます**。Apache は後ろに書いた決まりを優先するので、古い決まりが後ろに残ると、`/docs` が訪問者画面のユーザーで開くことがあります。このときは画面の知らせも出ません。
    - 今ある `<Directory "…/public">` の中に貼るときは、出力の最初と最後の Directory の行を除きます。VirtualHost に書けないサーバーで公開ディレクトリの `.htaccess` に貼るときも、同じです。
- **組み込み直すとき**：`basic_auth_areas`・`basic_auth_open_paths`・`route.admin_path` を変えたときと、プロジェクトの場所を変えたときです。`php artisan config:cache` の後にコマンドを実行します。
- **貼り忘れの知らせ**：決まりが見つからない範囲の枠に、画面が黄色い知らせを出します。決まりと一緒に書く `SetEnv` の値を、今の設定と比べています。URL だけを変えて組み込み直していないときも出ます。手で書いた決まりには `SetEnv` が無いので、認証は掛かっていても知らせが出ます。コマンドの出力に置き換えると消えます。Apache を通さない手元の開発サーバーでは、いつも出ます。
- **範囲を足す**：`config/neobit.php` の `security` の節に書くと、管理画面に枠が増えます。

    ```php
    'basic_auth_areas' => [
        'docs' => ['label' => '資料ページ', 'path' => 'docs'],
        'partner' => ['label' => '取引先ページ', 'path' => 'partner/files'],
    ],
    ```

    | 項目 | 書き方 |
    |---|---|
    | 範囲の名前（`docs`） | 英小文字で始まる10文字までの英小文字・数字・`_`。`site`・`admin` は使えません。ファイルの名前とユーザーの行に使うので、後から変えません |
    | `label` | 画面に出す名前 |
    | `path` | 掛ける URL の頭。その URL と、その下の全部に掛かります。静的なファイルのディレクトリでも、Laravel の画面でもかまいません。`docs` は `/docs2` には掛かりません。使えるのは半角の英数字と `-`・`_`・`.`・`~` を `/` でつないだものです。`.` で始まる名前と、管理画面の URL・その上と下は書けません |

    書き方が悪いと、「ベーシック認証」の画面とコマンドがエラーになります。読み飛ばすと、その場所が守られていると思い込むためです。
- **範囲が重なるとき**：URL の長いほうの決まりだけが働きます。訪問者画面と `docs` の両方に掛けると、`/docs` は `docs` のユーザーだけで開け、訪問者画面のユーザーでは開けません。`docs` を外すと、`/docs` にも訪問者画面の認証が掛かります。
- **範囲をやめるとき**：先に画面で外し、ユーザーを削除してから、設定から消します。先に設定から消すと、枠が画面から無くなり、認証が掛かったまま外せなくなります。そのときは、サーバーで目印のファイルを消します。
- **掛けない URL**：訪問者画面に掛けても認証なしで開ける URL は、`security.basic_auth_open_paths` に書きます。その下の全部も開けます。`maintenance_open_paths` と違い、`*` は書けません。既定は、死活監視の `up` と `.well-known` です。memsys は、メルマガの配信停止の `mail/unsubscribe` を足しています。`/.well-known` は、Let's Encrypt（certbot）が証明書を更新するたびに外から開いて確かめる場所（`/.well-known/acme-challenge/`）で、掛けると更新が失敗し、気付かないと証明書が切れます。`security.txt` など、外から読まれる前提のものも置かれます。管理画面の下は、書かなくても入ります。訪問者画面に掛けても管理画面には掛からず、管理画面に掛けても訪問者画面には掛かりません。
- **内部リダイレクトした2回目の判断では掛けません**（`-z %{ENV:REDIRECT_STATUS}`）。`/up` など Laravel が返す URL は、`public/.htaccess` が `index.php` に内部リダイレクトし（ブラウザの URL は変わりません）、Apache はその要求でもう一度 `<If>` を判断します。そのときの `%{REQUEST_URI}` は `/index.php` なので、これが無いと掛けない URL に当たらず、`/up`・`/mail/unsubscribe` と管理画面にも、訪問者画面の認証が掛かります。`REDIRECT_STATUS` は Apache が内部リダイレクトのときにだけ付ける値で、外からは送り込めません。`/index.php` を直接開かれたときは1回目の判断なので、認証が掛かります。
- 組み込んだら、訪問者画面に掛けて、`curl -sI` で `/`（401）・`/up`（200）・`/.well-known/acme-challenge/test`（401 以外）を確かめます。足した範囲は、その範囲に掛けて `/docs/`（401）を確かめます。
- **AuthName は範囲ごとに分かれています**（訪問者画面は `Restricted`、管理画面は `RestrictedAdmin`、足した範囲は `Restricted-docs`）。ブラウザは入れた ID とパスワードを、ホスト名と AuthName の組ごとに覚えます。同じ AuthName にすると、訪問者画面で入れたものを管理画面にも黙って送り、同じユーザーが両方にあれば、管理画面の窓が出ずに通ってしまいます。
- **サーバーの上で手で掛ける・外す**：管理画面を使わずに、目印のファイルを作る・消すだけで切り替えられます。パスワードを忘れて管理画面に入れなくなったときは、`admin.on` を消します。

    ```bash
    touch storage/app/basic_auth/admin.on   # 管理画面に掛ける
    rm storage/app/basic_auth/admin.on      # 外す
    ```
- **ユーザー**：範囲ごとに別々に持ちます。同じユーザー名を2つの範囲に作っても、別のユーザーです。追加と削除だけです。パスワードを変えるときは、削除して追加し直します。ユーザー名は半角の英数字と `-`・`_`・`.` で、`:` は使えません（ユーザー名とパスワードの区切りのため）。パスワードは8文字以上です。
- **締め出さない**：範囲ごとに、ユーザーが0人のときは掛けられず、掛けている間は最後のユーザーを削除できません。
- **操作ログ**：「ベーシック認証の変更」「ベーシック認証のユーザーの追加」「ベーシック認証のユーザーの削除」で残します。補足には範囲とユーザー名だけを残し、パスワードは残しません。
- **パスワードの総当たりは止めません**：認証するのは Laravel より手前の Apache なので、失敗の回数を数えられません。要るときは、サーバーの fail2ban などで止めます。
- **アクセス制限との関係**：別の仕組みで、互いに影響しません。アクセス制限で通している IP アドレスにも、ベーシック認証は掛かります。

---

[利用ガイドへ戻る](../guide.md)
