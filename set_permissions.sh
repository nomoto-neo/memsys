#!/bin/bash
# サーバーのファイルの持ち主・グループ・権限・setgid・ACL を、決まった形にそろえる。
# サーバーへ最初に置いたときと、権限が崩れたときに、Laravel プロジェクトのルート（artisan のあるディレクトリ）で root で実行する。
#   sudo bash set_permissions.sh            … 実行するコマンドと、今の確かめの結果を並べるだけ
#   sudo bash set_permissions.sh --apply    … 実際に変える
#   --owner 持ち主（既定 devapp）  --group 作業のグループ（既定 dev）  --web-user Web の利用者（既定 apache）
#   --static-user 公開ファイルを返す利用者（既定は Web の利用者と同じ）  --pool PHP-FPM のプールの名前（既定はディレクトリの名前）
# Web の利用者は、PHP を動かす利用者。PHP-FPM を apache と別の利用者で動かすサーバーでは、--static-user apache を付ける。
# 付けないと、Apache が公開ディレクトリを開けず、全部のページが 403 になる
#
# そろえる形。何度流しても同じ状態になる。
# - 全体：持ち主:作業のグループ。作業のグループは読み書き、Web の利用者は ACL で読むだけ、その他の人はなし
# - bootstrap/cache：全体と同じ。Web の利用者が書けないので、設定のキャッシュ・コンパイル済みの画面・改ざん監視の記録を Web の側から書き換えられない
# - storage の下：持ち主は Web の利用者。Web の利用者も ACL で読み書きできる
# - set_permissions.writable に書いたディレクトリ：storage と同じ。無ければ作る（WordPress のアップロードの置き場所など）
# - .env と .env. で始まる控え（.env.example・.env.unused を除く）：Web の利用者は読めない
# - 公開ファイルを返す利用者は、public・storage/app/public・storage/app/basic_auth だけを読める。そこまでの途中は、通り抜けるだけ
# - ディレクトリは全部 setgid と既定の ACL を付け、中に新しく作ったファイルも同じ形になるようにする

owner=devapp
group=dev
web=apache
static=
pool=
apply=0

# 引数
while [ $# -gt 0 ]; do
    case "$1" in
        --apply) apply=1 ;;
        --owner) owner="$2"; shift ;;
        --group) group="$2"; shift ;;
        --web-user) web="$2"; shift ;;
        --static-user) static="$2"; shift ;;
        --pool) pool="$2"; shift ;;
        *) echo "知らない引数です：$1"; exit 1 ;;
    esac
    shift
done

# 公開ファイルを返す利用者が Web の利用者と同じなら、分けて付ける権限は無い
[ "$static" != "$web" ] || static=

dir=$(pwd -P)

stop() {  # stop 理由 … 何も変えずに止める
    echo "NG  $1"
    echo '何も変えずに止めました。'
    exit 1
}

# ---- 動かせるかの確かめ。どれかが欠けたら止める ----

[ "$(id -u)" -eq 0 ] || stop 'root で実行してください（sudo bash set_permissions.sh）。'
[ -f "$dir/artisan" ] || stop "artisan がありません。Laravel プロジェクトのルートで実行してください（今の場所：$dir）。"
id "$owner" > /dev/null 2>&1 || stop "利用者 $owner がいません。"
id "$web" > /dev/null 2>&1 || stop "利用者 $web がいません。"
[ -z "$static" ] || id "$static" > /dev/null 2>&1 || stop "利用者 $static がいません。"
getent group "$group" > /dev/null || stop "グループ $group がありません。"
command -v setfacl > /dev/null || stop 'setfacl がありません。acl のパッケージを入れてください。'

# Web の利用者が書き込むディレクトリ。storage のほかに、案件が set_permissions.writable に1行に1つ書いたもの。
# プロジェクトの外を変えないよう、/ で始まるパス・.. を含むパス・シンボリックリンクは止める
writable=()
writable_file="$dir/set_permissions.writable"
if [ -f "$writable_file" ]; then
    while IFS= read -r line || [ -n "$line" ]; do
        # 前後の空白・改行の CR・末尾の / を外す。空の行と # の行は読み飛ばす
        line=$(printf '%s' "$line" | tr -d '\r' | sed 's/^[[:space:]]*//; s/[[:space:]]*$//; s:/*$::')
        case "$line" in
            '' | '#'*) continue ;;
            /* | *..*) stop "set_permissions.writable に、プロジェクトの外を指し得るパスがあります：$line" ;;
        esac
        [ -L "$dir/$line" ] && stop "set_permissions.writable のパスが、シンボリックリンクです：$line"
        writable+=("$line")
    done < "$writable_file"
fi

# アプリケーション名は .env の APP_NAME。書いていなければディレクトリの名前
app_name=$(grep -m1 '^APP_NAME=' "$dir/.env" 2> /dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$app_name" ] || app_name=$(basename "$dir")

echo "${app_name}（.env の APP_NAME）の権限を確かめます：$dir"
echo "持ち主：$owner　作業のグループ：$group　Web の利用者：$web${static:+　公開ファイルを返す利用者：$static}"
echo
echo '---- 確かめ ----'

# SELinux は最初に Disabled にしている。違えば設定の漏れなので止める
if command -v getenforce > /dev/null; then
    selinux=$(getenforce)
    if [ "$selinux" != 'Disabled' ]; then
        stop "SELinux が $selinux です。このサーバーでは最初に Disabled にしています。設定の漏れなので、/etc/selinux/config を確かめてください。"
    fi
    echo 'OK  SELinux は Disabled です'
else
    echo 'OK  SELinux は入っていません'
fi

# Web の利用者が作業のグループに入っていると、グループで書けるコードを Web の側から書き換えられる。知らせるだけ
for user in "$web" ${static:+"$static"}; do
    if id -nG "$user" | tr ' ' '\n' | grep -qx "$group"; then
        echo "警告  $user が $group グループに入っています。コードを Web の側から書き換えられるので、外してください（gpasswd -d $user $group）。"
    else
        echo "OK  $user は $group グループに入っていません"
    fi
done

# PHP-FPM のプールが Web の利用者で動いていないと、storage の下のファイルの持ち主がずれる。知らせるだけ
# pm = ondemand では暇な間ワーカーが止まっているので、プロセスではなくプールの設定の user を読む
site=${pool:-$(basename "$dir")}
pool_dir=/etc/php-fpm.d
# 設定のファイルの名前・プールの名前・user を、タブ区切りで1プール1行に並べる
pools=$(awk -v OFS='\t' '
    FNR == 1 { pool = "" }
    /^[[:space:]]*\[[^]]+\][[:space:]]*$/ { pool = $0; gsub(/[][[:space:]]/, "", pool); next }
    /^[[:space:]]*user[[:space:]]*=/ {
        user = $0; sub(/^[^=]*=[[:space:]]*/, "", user); sub(/[[:space:];].*$/, "", user)
        file = FILENAME; sub(/.*\//, "", file)
        print file, pool, user
    }
' "$pool_dir"/*.conf 2> /dev/null)
# このサイトのプールは、プールの名前か設定のファイルの名前が、--pool の名前（省けばディレクトリの名前）と同じもの
site_pool=$(echo "$pools" | awk -F'\t' -v site="$site" '$1 == site ".conf" || $2 == site' | head -n1)

if [ -n "$site_pool" ]; then
    # このサイトのプールが見つかったとき：その user だけで判断する
    IFS=$'\t' read -r pool_file pool_name pool_user <<< "$site_pool"
    if [ "$pool_user" = "$web" ]; then
        echo "OK  PHP-FPM のプール $pool_name は $web で動きます（$pool_dir/$pool_file）"
    else
        echo "警告  PHP-FPM のプール $pool_name が $web 以外（$pool_user）で動きます。$pool_dir/$pool_file の user・group を確かめてください。"
    fi
elif [ -n "$pools" ]; then
    # 同じ名前のプールが無いとき：全部のプールを並べて、どれがこのサイトのものかを確かめてもらう
    pool_list=$(echo "$pools" | awk -F'\t' '{ printf "%s%s：%s", sep, $1, $3; sep = "、" }')
    echo "警告  $site という名前の PHP-FPM のプールがありません（$pool_list）。このサイトのプールの user を確かめてください。"
else
    # プールの設定が読めないとき：動いているワーカーの利用者で判断する
    pool_users=$(ps -eo user:32,cmd | grep '[p]hp-fpm: pool' | awk '{print $1}' | sort -u)
    if [ -z "$pool_users" ]; then
        echo "警告  PHP-FPM のプールの設定（$pool_dir/*.conf）も、動いているワーカーも見つかりません。PHP-FPM の設定の場所と、動いているかを確かめてください。"
    elif [ "$pool_users" != "$web" ]; then
        echo "警告  PHP-FPM のプールが $web 以外（$(echo "$pool_users" | tr '\n' ' ')）で動いています。プールの user・group を確かめてください。"
    else
        echo "OK  PHP-FPM のプールは $web で動いています"
    fi
fi

echo
if [ $apply -eq 1 ]; then
    echo '---- 実行するコマンド ----'
else
    echo '---- 実行するコマンド（--apply を付けると実行します） ----'
fi

run() {  # run コマンド … 並べる。--apply のときは実行し、失敗したら止める
    echo "$*"
    if [ $apply -eq 1 ] && ! "$@"; then
        echo 'NG  上のコマンドが失敗しました。途中で止めました。'
        exit 1
    fi
}

# set_permissions.writable に書いたディレクトリが無ければ作る。下の全体の手順で、ほかと同じ形にそろう
for path in "${writable[@]}"; do
    [ -d "$dir/$path" ] || run mkdir -p "$dir/$path"
done

# コンパイル済みの画面の置き場所。無いと view:cache が止まる。サーバーへ送らないので、ここで作る
run mkdir -p "$dir/bootstrap/cache/views"

# 公開ファイルを返す利用者が読むディレクトリ。storage の下の2つは、後から PHP が作ると権限が付かないので、先に作る。
# basic_auth は、Apache が中の目印を見て認証を掛けるので、読めないと認証が掛からないまま開いてしまう
static_dirs=()
if [ -n "$static" ]; then
    static_dirs=("$dir/public" "$dir/storage/app/public" "$dir/storage/app/basic_auth")
    run mkdir -p "${static_dirs[@]}"
fi

# 持ち主。シンボリックリンク（public/storage）は辿らず、リンクそのものを変える
run chown -hR "$owner:$group" "$dir"
run chown -hR "$web:$group" "$dir/storage"

# 権限。X はディレクトリと、もともと実行できるファイルにだけ付く。vendor/bin などの実行の権限を消さないため
run chmod -R u+rwX,g+rwX,o-rwx "$dir"
run find "$dir" -type d -exec chmod g+s {} +

# Web の利用者は読むだけ。既定の ACL はディレクトリにしか付けられないので、ディレクトリだけに付ける
run setfacl -R -m "u:$web:rX" "$dir"
run find "$dir" -type d -exec setfacl -m "d:u::rwx,d:u:$web:rx,d:g::rwx,d:o::---" {} +

# storage の下は、Web の利用者も読み書き
run setfacl -R -m "u:$web:rwX" "$dir/storage"
run find "$dir/storage" -type d -exec setfacl -m "d:u:$web:rwx" {} +

# set_permissions.writable に書いたディレクトリも、storage と同じ形にする
for path in "${writable[@]}"; do
    run chown -hR "$web:$group" "$dir/$path"
    run setfacl -R -m "u:$web:rwX" "$dir/$path"
    run find "$dir/$path" -type d -exec setfacl -m "d:u:$web:rwx" {} +
done

# 公開ファイルを返す利用者。途中のディレクトリは通り抜けるだけにし、読めるのは返すファイルとベーシック認証のファイルだけにする
if [ -n "$static" ]; then
    run setfacl -m "u:$static:x" "$dir" "$dir/storage" "$dir/storage/app"
    for path in "${static_dirs[@]}"; do
        run setfacl -R -m "u:$static:rX" "$path"
        run find "$path" -type d -exec setfacl -m "d:u:$static:rx" {} +
    done
fi

# .env と、秘密が入り得る控えは、Web の利用者から読めなくする。設定は config:cache で読ませる
for env_file in "$dir"/.env "$dir"/.env.*; do
    case "$(basename "$env_file")" in
        .env.example | .env.unused) continue ;;
    esac
    [ -f "$env_file" ] || continue
    run setfacl -x "u:$web" "$env_file"
done

echo
echo "---- $web で試した結果 ----"
ng=0

can() {  # can 期待（yes・no） 説明 test の引数 … $user の権限で試し、期待どおりかを並べる
    local expect=$1 label=$2
    shift 2
    if sudo -u "$user" test "$@"; then actual=yes; else actual=no; fi
    if [ "$actual" = "$expect" ]; then
        echo "OK  $label"
    else
        echo "NG  $label"; ng=1
    fi
}

user=$web
can no  '.env を読めない'              -r "$dir/.env"
can no  'bootstrap/cache に書けない'   -w "$dir/bootstrap/cache"
can no  'bootstrap/cache/views に書けない' -w "$dir/bootstrap/cache/views"
can yes 'storage/logs に書ける'        -w "$dir/storage/logs"
can yes 'public/index.php を読める'    -r "$dir/public/index.php"
can no  'app/ に書けない'              -w "$dir/app"
can no  'public に書けない'            -w "$dir/public"
for path in "${writable[@]}"; do
    can yes "$path に書ける（set_permissions.writable）" -w "$dir/$path"
done

if [ -n "$static" ]; then
    echo
    echo "---- $static で試した結果 ----"
    user=$static
    can yes 'public/index.php を読める'            -r "$dir/public/index.php"
    can yes 'storage/app/public を読める'          -r "$dir/storage/app/public"
    can yes 'storage/app/basic_auth を読める（ベーシック認証の目印）' -r "$dir/storage/app/basic_auth"
    can no  '.env を読めない'                      -r "$dir/.env"
    can no  'bootstrap/cache を読めない'           -r "$dir/bootstrap/cache"
    can no  'storage/logs を読めない'              -r "$dir/storage/logs"
    can no  'storage/app/private を読めない'       -r "$dir/storage/app/private"
    can no  'public に書けない'                    -w "$dir/public"
    can no  'storage/app/basic_auth に書けない'    -w "$dir/storage/app/basic_auth"
fi

# 持ち主（devapp）は、cron の neobit:rebuild で画面を作り直す
echo
echo "---- $owner で試した結果 ----"
can_owner() {  # can_owner 説明 パス … 持ち主の権限で書けるかを並べる
    if sudo -u "$owner" test -w "$2"; then
        echo "OK  $1"
    else
        echo "NG  $1"; ng=1
    fi
}
can_owner 'bootstrap/cache/views に書ける（画面の作り直し）' "$dir/bootstrap/cache/views"
can_owner 'bootstrap/cache に書ける（作り直した画面の入れ替え）' "$dir/bootstrap/cache"

# 作業のグループ（dev）の各自の利用者は、view:cache で画面を作り直す
echo
echo "---- $group で試した結果 ----"
can_group() {  # can_group 説明 パス … グループに書く権限があるかを並べる。ACL の mask も効くので、ls と同じ表示で見る
    if [ "$(stat -c %A "$2" | cut -c6)" = w ]; then
        echo "OK  $1"
    else
        echo "NG  $1"; ng=1
    fi
}
can_group 'bootstrap/cache/views に書ける（view:cache）' "$dir/bootstrap/cache/views"

echo
if [ $ng -eq 0 ]; then
    echo 'すべて決まった形です。'
elif [ $apply -eq 1 ]; then
    echo 'NG が残りました。上のコマンドの結果と、ディレクトリの上の階層の権限を確かめてください。'
    exit 1
else
    echo 'NG があります。--apply を付けて実行すると、決まった形にそろえます。'
fi
