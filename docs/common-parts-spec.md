# 仕様メモ：訪問者の側の画面を、丸ごとの HTML と共通の部品で組み立てる（common-parts）

- 実装プロンプト：`docs/prompt/common-parts.md`（git で管理しない）
- 実装完了日：2026-12-30

## A. 概要

**目的・解決する課題**

- デザイナーが作る HTML は、1ページが丸ごと1ファイルになっている。レイアウトを継承する形では、`<head>` と `<body>` を切り離して本文だけを抜き出す手間がかかる
- `<body>` のクラスや `data-` の属性をページごとに変えるには、レイアウトへ渡す値を増やすことになる

**変えたこと**

- 訪問者・会員・企業会員の51画面を、`<!DOCTYPE html>` から `</html>` までを1つのファイルに書く形にした。共通の部分は `_common_` で始まる部品を `@include` する
- 管理画面は `@extends('layouts.admin')` のまま

**利用者から見た動き**

- 訪問者の側の画面の一番下に、`© サイト名` の1行が増えた
- パスワードの3画面で、同じお知らせが2つ並ぶことが無くなった
- ほかは変わらない

## B. 実装仕様

**部品**（`resources/views/`）

| 部品 | 中身 |
|---|---|
| `_common_head` | 文字コード・viewport・SEO のタグ・Bootstrap・`global.css`・`global.js` |
| `_common_header` | サイトの名前・グローバルナビ・ログインとマイページのボタン |
| `_common_messages` | 処理結果のメッセージ（`status`・`error`）と、パスキーの登録の案内。企業会員の画面も使う |
| `_common_footer` | フッター |
| `company/_common_head`・`_common_header`・`_common_footer` | 企業会員の分。題名は「画面の名前 - サイト名」で、SEO のタグは出さない |

**画面の組み立て**

1. 1行目に `@section('title', '…')`。`neobit::_seo_head` が、この値と管理画面の「SEO設定」からタイトルを決める
2. `<head>` に `_common_head` を置き、その画面だけの CSS・JS を後ろに直接書く
3. `<body>` に `_common_header`、本文、`_common_footer` の順に置く。本文の上に `neobit::_breadcrumbs`（企業会員には置かない）と `_common_messages` を置く
4. `<body>` の終わりに要るスクリプトは、`_common_footer` の後に直接書く

**変えたファイル**

- 画面：`resources/views/` の訪問者の側の51画面と、上の部品7つ。`layouts/app.blade.php`・`layouts/company.blade.php` は消した
- 設定：`neobit.layouts.app` を無くした（`config/neobit.php`、フレームワークの `config/neobit/layouts.php` と `stubs/config/neobit.php`）
- 道具：`tools/tpl2blade.php` が共通の部分に付ける印の文、`check_latest.sh` の確かめる項目
- 文書：利用ガイドの `blade.md`・`rules.md`・`seo.md`・`upload.md` など
- テスト：`tests/Feature/CommonPartsTest.php`（新規）、`tests/Feature/Auth/MemberPasswordTest.php`（1件足した）

## C. 前提・依存

- `_common_head` は `neobit::_seo_head`、`_common_messages` は `neobit::_passkey_suggest` を取り込む
- フレームワークの部品（`neobit::_*`）が `@push` を使わないこと。訪問者の側からも取り込むため、テストで確かめている
- `layouts/app.blade.php` を継承する書き方の案件も、そのまま動く。フレームワークの画面のうちレイアウトを継承するものは、どれも管理画面だけのため

## D. 設計判断とトレードオフ

- **丸ごとの HTML にした**：もらった HTML のナビやフッターを部品に置き換えるだけで済み、`<body>` の属性もそのまま残せる。代わりに、本文を囲む `<div>` や部品の並びを変えるときは、全部の画面を直すことになる。一括で置き換えられるよう、囲みの書き方を全画面で同じにした
- **管理画面はレイアウトのままにした**：フレームワークが持つ管理画面は、案件のレイアウトを継承する必要がある。案件の管理画面だけを丸ごとの HTML にすると、2つの形が混ざる
- **部品に値を渡さない**：渡す値を増やすと、レイアウトへ値を渡すのと同じことになる
- **開くタグと閉じるタグを別々の部品に分けない**：片方だけを直して、組が崩れるのを防ぐ
- **ログインやマイページも同じ形にした**：訪問者の側に2つの形があると、画面を足すときに迷う

## E. 課題・懸念点

- 本文や部品の中で `@push('head-extra')` と書くと、`<head>` を出した後なので、エラーも出ずに消える。画面と部品に `@push` があればテストが知らせる
- 部品を入れ忘れると、SEO のタグや処理結果のメッセージが抜ける。これもテストが知らせる
- 企業会員の `<head>` は、Bootstrap と `global.css`・`global.js` の行を訪問者の側と別に持つ。版を上げるときは両方を直す

## F. セキュリティ・権限・データ整合性の注意

- ルート・権限・保存の処理は変えていない
- CDN から読む CSS・JS の `integrity` は、そのまま部品と画面へ移した
- CSRF の `<meta>` は、要る画面だけに置く形のまま

## G. テスト状況

- `CommonPartsTest`（3件）：どの画面も部品を決まった順に1回ずつ取り込んでいる、`<head>` などが1つずつある、画面と部品に `@extends`・`@push`・`@stack` が無い。画面は `resources/views/` から集めるので、足した画面も対象になる
- `MemberPasswordTest`：お知らせが1回だけ出る
- 書き換える前と後の HTML を、テストが開いた約1,050ページと、テストが開かない7画面で比べた。空白とフッターを除くと、訪問者の側は全部同じだった
- トップ・ログイン・お問い合わせ・企業会員のログインは、手元のブラウザーで開いて確かめた
- 全体：681件が通った。Pint・`check_latest.sh` も問題なし

## H. 今後の改善提案・TODO

- 実際の案件の画面も、この形にそろえる
