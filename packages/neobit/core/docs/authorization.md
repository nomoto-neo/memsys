[利用ガイド](../guide.md) ＞ 権限

# 権限

**ファイル**：`app/Policies/StaffPolicy.php`・`app/Http/Middleware/EnsureStaffIsManager.php`　**実例**：スタッフ

- **URL 単位で判断するもの**（一覧・新規登録など、管理者だけが使える機能）：ルートを `Route::middleware('acl.manager')` のグループに入れます。
- **1件ごとの判断**（本人か管理者なら編集できる、自分自身は削除できない、削除済みは編集できない、など）：`app/Policies/<モデル名>Policy.php` にメソッドを書くと、名前の対応で自動的に使われます。同じ判断を3か所から使います。
  - ルート：`->middleware('can:update,staff')`（false なら 403）
  - 画面：`@can('update', $staff)`（ボタンやリンクの出し分け）
  - コントローラー：`Auth::guard('admin')->user()->can('updateAcl', $staff ?? Staff::class)`
- 権限によって入力欄を出さない項目は、`rules()` で `'exclude'` にし、`saveValues()` の `$saveFieldNames` からも外します（外さないと NULL で上書きしてしまう。実例：スタッフの権限）。
- 管理者かどうかの判定は `Staff::isManager()` です。

## 権限の段階を足す

スタッフと管理者の間に、部門長のような段階を足すときの手順です。直すのは案件の側だけで、フレームワークは変わりません。

1. **段階**：`app/Enums/StaffAcl.php` に case を足し、`LABELS` に名前を足します。
   - 値は、今ある値と重ならない数にします（例：`SectionLeader = 2`）。今のデータを書き換えずに済むためです。
   - 選択肢・入力の検証・CSV はコード表から作るので、これで部門長が出ます。選択肢は `LABELS` に書いた順に並びます。
2. **判定**：`Staff` の `isManager()` の隣に、判定のメソッドを足します。値の大小は権限の上下と合わないので、値を比べずに、当てはまる段階を書き並べます。

   ```php
   /** 部門長以上かどうか */
   public function isSectionLeaderOrAbove(): bool
   {
       return in_array($this->acl, [StaffAcl::SectionLeader, StaffAcl::Manager], true);
   }
   ```

3. **URL 単位の判断**：ミドルウェアを用意して、部門長にも使わせる画面をそのグループに入れます。
   - `EnsureStaffIsManager` を写してミドルウェアを作ります。
   - `bootstrap/app.php` に短い名前で登録します（例：`acl.section_leader`）。
   - 部門長にも使わせる画面は、`routes/admin.php` でそのグループに入れます。
4. **1件ごとの判断**：相手によって変わる判断（例：自分の部門のスタッフだけ編集できる）は、Policy に書きます。部門で分けるなら、スタッフに部門の列も要ります。
5. **画面**：`isManager()` でボタンやリンクを出し分けているところのうち、部門長にも出すものは、新しい判定に替えます。

- 権限を変えてよいか（`StaffPolicy::updateAcl()`）は、管理者だけのままにします。部門長が自分の権限を上げられないようにするためです。

## 機能ごとに権限を分ける

「この人はニュースだけ」「この人は会員を見るだけ」のように、機能ごとに、できることを人によって変えるときの作り方です。上の「段階」は上下の1列ですが、こちらは機能と操作の組み合わせで選びます。直すのは案件の側だけで、フレームワークは変わりません。

1. **機能と操作の一覧**：列挙型を2つ作ります。`StaffAcl` と同じくコード表として使えるようにし、名前は冒頭の `LABELS` に書きます。
   - `app/Enums/StaffFunction.php`：機能。値は文字列にします（`news`・`member` など。後から足せるように）。
   - `app/Enums/StaffAbility.php`：操作。閲覧（`view`）・追加と削除（`add`）・修正（`update`）の3つです。
   - CSV のダウンロードのように、まとめて持ち出せる操作は、機能として別に立てます。閲覧だけの人に、全件を渡さずに済みます。
2. **保存する列**：`t_staffs` に `permissions` の列（JSON）を足し、`$casts` を `array` にします。値は `news.update` のように「機能.操作」の文字列を並べます。入れ子の配列にすると、確認画面の hidden でキーが失われます。
3. **判定**：`Staff` に判定のメソッドを足します。列挙型の `from()` を通すので、ルートや画面で機能の名前を書き間違えると、エラーになって気付けます。

   ```php
   /** その機能で、書いた操作のどれか1つをしてよいか。例：hasPermission('news', 'add', 'update') */
   public function hasPermission(string $function, string ...$abilities): bool
   {
       $function = StaffFunction::from($function);
       $abilities = array_map(StaffAbility::from(...), $abilities);

       // 閲覧は、どれか1つの操作があればよい。修正のできる人が、一覧を開けないことが無いようにするため
       if (in_array(StaffAbility::View, $abilities, true)) {
           $abilities = StaffAbility::cases();
       }

       foreach ($abilities as $ability) {
           if (in_array($function->value.'.'.$ability->value, $this->permissions ?? [], true)) {
               return true;
           }
       }

       return false;
   }
   ```

4. **ルート**：判定を呼ぶミドルウェアを作り、`bootstrap/app.php` に短い名前で登録します（例：`staff.permission`）。守りはルートで行います。メニューやボタンを隠すだけでは、URL を直に開かれます。

   ```php
   // ミドルウェア。権限が無ければ403
   public function handle(Request $request, Closure $next, string $function, string ...$abilities): Response
   {
       abort_unless(Auth::guard('admin')->user()->hasPermission($function, ...$abilities), 403);

       return $next($request);
   }
   ```

   ```php
   // routes/admin.php。/news/{news}は、/news/createを記事のidとして扱わないよう、後に書く
   Route::middleware('staff.permission:news,add')->group(function () {
       // 登録・削除
   });
   Route::middleware('staff.permission:news,update')->group(function () {
       // 編集
   });
   Route::middleware('staff.permission:news,view')->group(function () {
       // 一覧・詳細
   });
   ```

   - 登録と編集の両方で使うルート（アップロードなど）は、`staff.permission:news,add,update` のように並べます。
5. **メニューとボタン**：同じ `hasPermission()` で出し分けます。
6. **スタッフの登録・編集の画面**：機能の行と操作の列でチェックの欄（`permissions[]`）を並べます。`rules()` では、決めた組み合わせの値だけを `Rule::in()` で受け付けます。

気を付けること。

- **管理者かどうか（`isManager()`）とは別に決まります**。管理者は、操作ログやアクセス制限などのフレームワークの画面を使える人です（`acl.manager`）。管理者なら全部の機能を使えることにするかは、案件で決めます。上の例では使えないので、管理者にも機能の権限を付けます。
- **スタッフの管理を任せた人は、自分にもほかの人にも、どの機能の権限でも付けられます**。任せる人を絞るか、権限の欄を変えられるのは管理者だけにします（上の「権限によって入力欄を出さない項目」の書き方）。
- **権限の列を足した時点では、今いるスタッフは何も使えません**。最初の1人の権限を、シーダーかマイグレーションで入れておきます。
- 機能を足したら、一覧の列挙型とルートの両方に書きます。ルートに書き忘れると、ログインした全員が使えます。

---

[利用ガイドへ戻る](../guide.md)
