#!/bin/bash
# フレームワーク（packages/neobit/core/）の版を、配る用のリポジトリへ渡せる形に取り出す。
# 開発する人が、手元の memsys で Git Bash から実行する。手順の全体は docs/release-core-spec.md にある。
#   bash tools/release-core.sh v1.1.0
#
# 確かめて、取り出して、送るコマンドを出して止まる。送るのは、人が中身を確かめてから打つ。
# 1つの版を1つのコミットにして渡す。開発の途中の姿と、memsys の側の事情を書いたメッセージを、案件に配らないため。
#
# 環境変数 NEOBIT_CORE_REMOTE で、配る用のリポジトリの場所を差し替えられる。手元の仮のリポジトリで確かめるときに使う。

package=packages/neobit/core
remote="${NEOBIT_CORE_REMOTE:-git@github.com:neobitjp/neobit-core.git}"
version="$1"

ng() {  # ng 文言 … 理由を出して止める
    echo "NG  $1"
    exit 1
}

# どこから実行しても、memsys の直下で動かす
cd "$(dirname "$0")/.." || exit 1

# ---- すぐに済む確かめ ----

[[ "$version" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]] || ng "番号は v1.2.3 の形で指定してください"

# 取り出すのは、コミット済みの main の中身だけにする
[ "$(git branch --show-current)" = main ] || ng "main にいません。main に切り替えてください"
changes=$(git status --porcelain) || ng "git の状態を読めません"
[ -z "$changes" ] || ng "コミットしていない変更か、git に入れていないファイルがあります。片付けてください"
head=$(git rev-parse HEAD)
echo "OK  main にいて、コミットしていない変更はありません"

# 変更の記録に、日付の入ったこの版の欄があること。欄の中身は、版のコミットのメッセージにも使う
changelog=$(git show "$head:$package/CHANGELOG.md") || ng "CHANGELOG.md を読めません"
heading=$(grep -F "## $version（" <<< "$changelog" | head -1)
[ -n "$heading" ] || ng "CHANGELOG.md に $version の欄がありません。書いてコミットしてください"
[[ "$heading" != *未リリース* ]] || ng "CHANGELOG.md の $version が（未リリース）のままです。日付に直してコミットしてください"
[[ "$heading" =~ ^"## $version（"[0-9]{4}-[0-9]{2}-[0-9]{2}"）"$ ]] || ng "CHANGELOG.md の見出しを「## $version（2027-01-10）」の形にしてください"
notes=$(awk -v heading="$heading" '$0 == heading { inside = 1; next } /^## / { inside = 0 } inside' <<< "$changelog")
[ -n "${notes//[[:space:]]/}" ] || ng "CHANGELOG.md の $version の欄が空です。変わったことを書いてください"
echo "OK  CHANGELOG.md に ${heading#\#\# }の欄があります"

[ -z "$(git tag -l "core-$version")" ] || ng "タグ core-$version がもうあります。送る前にやり直すなら git tag -d core-$version で消してください"

# ---- 配る用のリポジトリとの確かめ ----

# 読めないときに「空」と見なすと、最初の版として取り出してしまうので、必ず止める
refs=$(git ls-remote "$remote") || ng "配る用のリポジトリを読めません。GitHub につながるかと、鍵を確かめてください"
parent=$(awk '$2 == "refs/heads/main" { print $1 }' <<< "$refs")
previous=$(sed -nE 's#^.*refs/tags/(v[0-9]+\.[0-9]+\.[0-9]+)$#\1#p' <<< "$refs" | sort -V | tail -1)
exported=$(git tag -l 'core-v*' | sed 's/^core-//' | sort -V | tail -1)

# 前に取り出した版が送られていないと、版が抜けたままつながる
if [ -n "$exported" ] && [ "$exported" != "$previous" ] && [ "$(printf '%s\n' "$exported" "$previous" | sort -V | tail -1)" = "$exported" ]; then
    ng "取り出した $exported が、配る用のリポジトリに送られていません。先に送るか、git tag -d core-$exported で取り消してください"
fi

if [ -n "$previous" ]; then
    # 2つ目以降の版。番号が進んでいて、配る用のリポジトリが前の版のままであること
    [ "$version" != "$previous" ] || ng "$version はもう配っています。次の番号にしてください"
    [ "$(printf '%s\n' "$version" "$previous" | sort -V | tail -1)" = "$version" ] || ng "$version は、前の版 $previous より前の番号です"
    [ -n "$parent" ] || ng "配る用のリポジトリに main がありません。$previous を送ったときの状態を確かめてください"
    git rev-parse --verify --quiet "refs/tags/core-$previous" > /dev/null || ng "memsys にタグ core-$previous がありません。git fetch --tags origin で取ってきてください"
    git fetch --quiet --no-tags "$remote" refs/heads/main || ng "配る用のリポジトリの main を取ってこられません"
    [ "$(git rev-parse "$parent^{tree}")" = "$(git rev-parse "core-$previous:$package")" ] || ng "配る用のリポジトリの中身が、memsys の $previous と違います。直接直したところを memsys に持ち帰ってください"
    echo "OK  配る用のリポジトリの前の版は $previous です。直接直されたところはありません"
else
    # 最初の版。配る用のリポジトリが空であること
    [ -z "$refs" ] || ng "配る用のリポジトリに、版のタグが無いのに中身があります。空にするか、中身を確かめてください"
    echo "OK  配る用のリポジトリは空です。最初の版として取り出します"
fi

# ---- テスト ----

# 設定のキャッシュがあると、テストが手元の DB につながるので、先に消す
php artisan config:clear > /dev/null || ng "設定のキャッシュを消せません"
php artisan test || ng "テストが通りません。直してコミットしてから、もう一度実行してください"
echo "OK  テストが通りました"

# ---- 取り出し ----

# パッケージの中身を1つのコミットにする。前の版を親にして、版を一列に並べる
commit=$(printf '%s\n\n%s\n\nmemsys: %s\n' "$version" "$(sed '/./,$!d' <<< "$notes")" "$head" \
    | git commit-tree "$head:$package" ${parent:+-p "$parent"}) || ng "取り出せません。git の user.name と user.email を確かめてください"

# どのコミットから出した版かを、memsys に残す
git tag "core-$version" "$head" || ng "タグ core-$version を付けられません"

echo
echo "---- 出すもの ----"
echo "版            $version"
echo "memsys        ${head:0:7}（タグ core-$version を付けました）"
echo "ファイルの数  $(git ls-tree -r --name-only "$commit" | wc -l | tr -d ' ')"
if [ -n "$parent" ]; then
    echo "前の版からの違い"
    git -c core.quotepath=off diff --name-status "$parent" "$commit" | sed 's/^/ /'
    echo "前の版からのコミット"
    git log --format=' %h %s' "core-$previous..$head" -- "$package"
else
    echo "最初の版です"
fi

echo
echo "---- 送るコマンド（確かめてから、上から順に打ってください） ----"
echo "git push origin main core-$version"
echo "git push --atomic $remote $commit:refs/heads/main $commit:refs/tags/$version"
echo
echo "中のファイルを見るとき      ：git ls-tree -r --name-only $commit"
echo "送る前にやり直すとき        ：git tag -d core-$version"
