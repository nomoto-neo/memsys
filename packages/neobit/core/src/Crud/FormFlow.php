<?php

namespace Neobit\Core\Crud;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Enums\OperationLogActionType;
use Neobit\Core\Operations\OperationRecorder;

/**
 * 入力・確認・保存と削除の共通処理。管理画面の登録・編集と、お問い合わせフォームで使う。
 *
 * ルートから呼ばれる入口のメソッドはコントローラーに残し、その中の検証・確認画面の値の
 * 組み立て・保存の手順だけを受け持つ。入口を残すのは、ルートとメソッドを1対1に保つためと、
 * URLのidからモデルを探して渡す仕組みが、引数にNews $newsのような型が無いと働かないため。
 * 確認画面を挟まないコーナーは、store()・update()からそのままsaveData()を呼べばよい。
 *
 * ■ コントローラーが必ず用意するもの
 * - rules($record)            検証のルール。$recordは新規登録ならnull、更新なら対象のモデル。
 *                             使わないなら引数なしのrules()でよい
 * - saveValues($validated, $record)
 *                             保存する値（列 => 値）。ここで返した列だけを保存する。入力値を
 *                             そのまま保存する列はpickValues()で取り出し、入力値をそのまま
 *                             使わない列（ハッシュ値にしたパスワード、操作したスタッフのidなど）は
 *                             その後に足す
 * - formValues($record)       モデルの今の値を、フォームに出す値の形にする（日付の書式など）。
 *                             詳細・編集の画面が無いコーナーでは要らない
 *
 * ■ 必要なときだけ用意するもの
 * - defaultValues()                   新規登録のフォームに出す初期値
 * - prepareInput($validated)          検証の後、確認画面と保存の前の整形。例：safe_html()
 * - afterSave($record, $validated, $changedFields)
 *                                     保存の直後の処理。例：関連テーブルのsync()。$changedFieldsは
 *                                     更新で値が変わった列で、列の名前 => 変わる前の値。使わなければ
 *                                     引数に書かなくてよい。新規登録とCSV取り込みでは空
 * - operationLogActionType($created)  操作ログに残す操作の種類。登録・更新とは別の名前で残したい
 *                                     コーナーで書く。例：一斉メールの送信
 * - beforeDelete($record)             削除の直前の処理。例：関連テーブルのdetach()
 * 何もしない版がこのトレイトにあり、コントローラーに同じ名前で書けばそちらが使われる。
 *
 * 必ず用意するものをabstractにしていないのは、abstractにするとコントローラーの引数の型を
 * Modelにしなければならず、News $newsのように書けなくなるため。書き忘れると、呼ばれたときに
 * メソッドが無いというエラーになる。
 *
 * ■ トランザクション
 * saveData()とdeleteData()は、本体・アップロード・afterSave()・beforeDelete()の中の書き込みまで
 * 1つのトランザクションで行う。afterSave()などの中で自分でトランザクションを書く必要は無い。
 *
 * ■ 操作ログ
 * saveData()とdeleteData()は、操作ログを書く（Neobit\Core\Operations\OperationRecorder）。
 * 更新では、値が変わった列の名前も残す。値は残さない。コントローラーに書くものは無い。
 * 誰もログインしていない訪問者の保存も、操作した人を空にして残す。
 *
 * ■ アップロード
 * コントローラーがAjaxFileUploadも使っていれば、$inputの組み立てと保存のときにその処理も呼ぶ。
 * コントローラーの書き方はアップロードの有無で変わらない。
 *
 * ■ 子テーブル
 * コントローラーがChildTablesも使っていれば、検証の前の空の行の除き方、$inputの組み立て、
 * 保存（アップロードの確定の後）、削除（本体を消す前）のときにその処理も呼ぶ。
 * 組の子テーブルの変更は、操作ログの変わった列には入らない。
 *
 * ■ 同時の編集
 * 同じレコードを2つの画面で編集したとき、後から保存したほうが先の保存を消さないよう断る。
 * 編集の画面を開いたときのフォームの値のハッシュを$input['__form_hash']に入れ、確認画面へ進むときと
 * 保存のときに、DBの今の値から作ったハッシュと比べる。編集のフォームには、これを送るhiddenを1行書く。
 * フォームに無い列の変更では断らない。保存はフォームの列だけを書くので、その変更は消えないため。
 *
 * ■ 断ったときの戻り先
 * 検証のエラーと同時の編集で断ったときは、前の画面へ戻す。確認画面からの保存では、前の画面が
 * 確認画面になる。確認画面は送信でしか開けず、そのまま戻すと404になるので、確認画面を出すときに
 * 元の入力画面を覚えておき、そこへ戻す。
 */
trait FormFlow
{
    // ---- 同時の編集 ----

    /** 編集の画面を開いたときのフォームの値のハッシュを送る、hiddenの名前 */
    private const FORM_HASH_FIELD = '__form_hash';

    /** ほかの画面で更新されていたときの知らせ */
    private const FORM_CHANGED_MESSAGE = 'このデータはほかの画面で更新されたようです。';

    /** ほかの画面で更新されていたときに、入力画面へ戻す入力から外す項目。Laravelの検証のエラーと同じ */
    private const FORM_CHANGED_DONT_FLASH = [
        '_token',
        '_method',
        'current_password',
        'password',
        'password_confirmation',
    ];

    // ---- 断ったときの戻り先 ----

    /** 確認画面と、その元の入力画面の組を覚えるセッションのキー */
    private const INPUT_PAGES_SESSION_KEY = 'form_input_pages';

    /** 覚えておく組の数。同時に開いている確認画面の分があればよく、セッションが膨らまないように絞る */
    private const INPUT_PAGES_LIMIT = 20;

    /**
     * rules()から必須マークの配列を作る。$alsoRequiredの意味はrequired_fields()と同じ。
     * 例：新規登録のpassword_confirmationは、$this->requiredFields(null, ['password_confirmation'])
     */
    private function requiredFields(?Model $record = null, array $alsoRequired = []): array
    {
        // 必須のアップロードの欄（UPLOAD_FILESの'required' => true）は、rules()に無いので足す
        if (method_exists($this, 'requiredUploadFields')) {
            $alsoRequired = array_merge($alsoRequired, $this->requiredUploadFields());
        }

        return required_fields($this->rules($record), $alsoRequired);
    }

    /**
     * 入力値を検証してprepareInput()で整形して返す。確認画面と保存のどちらもここを通るので、
     * 確認画面に出る値と保存される値は必ず一致する。
     */
    private function validatedInput(Request $request, ?Model $record = null): array
    {
        // 子テーブルは、全部の項目が空の行を除いてから確かめる。確認画面へ進むときと保存のときの両方がここを通る
        if (method_exists($this, 'dropEmptyChildRows')) {
            $this->dropEmptyChildRows($request);
        }

        // 必須のアップロードの欄のルールを足す。今のファイルを、編集しているレコードの今の値と照らすため、ここで足す
        $rules = $this->rules($record);
        $requiredUploads = [];
        if (method_exists($this, 'requiredUploadRules')) {
            $requiredUploads += $this->requiredUploadRules($record);
        }
        if (method_exists($this, 'childTableRequiredRules')) {
            $requiredUploads += $this->childTableRequiredRules($request, $record);
        }
        foreach ($requiredUploads as $key => $keyRules) {
            $rules[$key] = array_merge((array) ($rules[$key] ?? []), $keyRules);
        }

        try {
            $validated = $request->validate($rules);
        } catch (ValidationException $e) {
            // 確認画面からの保存で落ちたときは、元の入力画面へ戻す
            $inputPage = $this->inputPageOfConfirm();

            throw $inputPage === null ? $e : $e->redirectTo($inputPage);
        }

        return $this->prepareInput($validated);
    }

    /** 確認画面に渡す$input。表示にもhiddenにもこれを使う。アップロードと子テーブルの項目は組み立て直した値を使う */
    private function confirmPageValues(Request $request, ?Model $record = null): array
    {
        $validated = $this->validatedInput($request, $record);

        $values = $this->groupFormValues($record, $validated) + $this->uploadFormValues($record, $validated)
            + $validated + $this->emptyFormValues($record);

        // 編集では、ほかの画面で更新されていないかを確かめ、ハッシュを「更新する」と「戻る」のフォームへ持ち回る
        if ($record !== null) {
            $this->ensureFormNotChanged($record, $request->input());
            $values[self::FORM_HASH_FIELD] = $request->input(self::FORM_HASH_FIELD);
        }

        // この後の保存を断ったときに戻せるよう、元の入力画面を覚えておく
        $this->rememberInputPage($request);

        return $values;
    }

    /**
     * 今出そうとしている確認画面と、その元の入力画面を組にして、セッションに覚える。
     * 確認画面は、URLのパスとクエリで見分ける。プロキシの後ろでは、ブラウザが送るURLとLaravelが作るURLとで、
     * httpsとhttpが食い違うことがあるため。
     */
    private function rememberInputPage(Request $request): void
    {
        $confirmPage = $request->getRequestUri();
        $inputPage = url()->previous();

        // 確認画面を読み直したときは、前に覚えた入力画面を残す。ほかのサイトのURLへは戻さない
        if ($this->pathAndQuery($inputPage) === $confirmPage || parse_url($inputPage, PHP_URL_HOST) !== $request->getHost()) {
            return;
        }

        // 新しいものを先頭に置き、古いものから捨てる
        $pages = [$confirmPage => $inputPage] + $request->session()->get(self::INPUT_PAGES_SESSION_KEY, []);
        $request->session()->put(self::INPUT_PAGES_SESSION_KEY, array_slice($pages, 0, self::INPUT_PAGES_LIMIT, true));
    }

    /** 前の画面が、覚えてある確認画面なら、その元の入力画面のURL。確認画面でなければnull */
    private function inputPageOfConfirm(): ?string
    {
        $pages = session()->get(self::INPUT_PAGES_SESSION_KEY, []);

        return $pages[$this->pathAndQuery(url()->previous())] ?? null;
    }

    /** URLのパスとクエリの部分 */
    private function pathAndQuery(string $url): string
    {
        $query = parse_url($url, PHP_URL_QUERY);

        return (parse_url($url, PHP_URL_PATH) ?: '/').($query === null || $query === false ? '' : '?'.$query);
    }

    /**
     * 新規登録・詳細・編集の画面に渡す$input。$recordがnullなら新規登録。
     * $sourceは入力し直している値で、確認画面から戻ったときや入力エラーのときのold()。
     * 優先するのは$source、formValues()（モデルの今の値）かdefaultValues()（初期値）、アップロードの項目の順。
     * パスワードのように再表示したくない項目は、呼ぶ側で$sourceから外して渡す。
     */
    private function inputPageValues(?Model $record, array $source = []): array
    {
        $base = $record === null ? $this->defaultValues() : $this->formValues($record);

        // 子テーブルは、入力し直していた値も行の並びを揃えた形に組み立て直すので、$sourceより先に置く。
        // SEOの欄は、モデルの列ではないので、記事のSEOの欄から組み立てる
        $values = $this->groupFormValues($record, $source) + $this->seoFormValues($record, $source) + $source + $base
            + $this->uploadFormValues($record, $source) + $this->emptyFormValues($record);

        // 編集では、フォームの値のハッシュを入れる。保存のときに、ほかの画面での更新を見つけるため
        if ($record !== null) {
            if (is_string($source[self::FORM_HASH_FIELD] ?? null)) {
                // 入力し直しているときは、最初に開いたときのハッシュを引き継ぐ
                $values[self::FORM_HASH_FIELD] = $source[self::FORM_HASH_FIELD];
            } elseif ($source === []) {
                // 入力し直していなければ、組み立てた値がDBの今の値そのものなので、そこから作る
                $values[self::FORM_HASH_FIELD] = hash('xxh128', serialize($values));
            } else {
                // ハッシュを持たない入力し直しは、DBの今の値から作る
                $values[self::FORM_HASH_FIELD] = $this->currentFormHash($record);
            }
        }

        return $values;
    }

    /**
     * DBの今の値から、編集の画面のフォームの値のハッシュを作る。
     * 守りのための値ではなく、食い違いを見つけるための値なので、秘密の鍵は使わない。
     */
    private function currentFormHash(Model $record): string
    {
        return $this->inputPageValues($record)[self::FORM_HASH_FIELD];
    }

    /**
     * 編集を始めたときから、ほかの画面でフォームの値が変わっていないかを確かめる。
     * 変わっていれば、後から保存して先の保存を消さないよう、入力画面へ戻して断る。入力した値は残し、
     * ハッシュだけを今のものに替えるので、もう一度進めば上書きできる。
     * 行を押さえて読み直してから比べる。保存のトランザクションの中で呼べば、比べてから保存するまでの間に、
     * 別の保存が割り込まない。$redirectToを省くと、検証のエラーと同じく、確認画面からなら元の入力画面へ、
     * ほかは前の画面へ戻す。
     */
    private function ensureFormNotChanged(Model $record, array $input, ?string $redirectTo = null): void
    {
        $locked = $record->newQueryWithoutScopes()->lockForUpdate()->findOrFail($record->getKey());
        $current = $this->currentFormHash($locked);
        $sent = $input[self::FORM_HASH_FIELD] ?? null;

        // 開いたときのハッシュが今と同じなら、そのまま進む。送られてこないときは、フォームの書き忘れも含めて断る
        if (is_string($sent) && hash_equals($current, $sent)) {
            return;
        }

        $redirectTo ??= $this->inputPageOfConfirm();
        $redirect = $redirectTo === null ? redirect()->back() : redirect()->to($redirectTo);

        throw new HttpResponseException($redirect
            ->withInput([self::FORM_HASH_FIELD => $current] + Arr::except($input, self::FORM_CHANGED_DONT_FLASH))
            ->with('error', self::FORM_CHANGED_MESSAGE));
    }

    /**
     * rules()にある項目の全部を、値をnullにして返す。$inputの最後に足して、値の無い項目も
     * キーだけは必ずあるようにする。画面で{{ $input['name'] }}のように、?? ''を付けずに
     * 書けるようにするため。チェックの無いチェックボックスのように、送られてこない項目もある。
     * 保存では、送られてこなかった項目とnullの項目を同じに扱うので、保存の結果は変わらない。
     */
    private function emptyFormValues(?Model $record): array
    {
        $empty = [];

        foreach (array_keys($this->rules($record)) as $key) {
            // 'prefecture.*'のような配列の要素のルールは、項目としては扱わない
            if (! str_contains((string) $key, '.')) {
                $empty[$key] = null;
            }
        }

        return $empty;
    }

    /** アップロードの項目の$input。AjaxFileUploadを使っていなければ空 */
    private function uploadFormValues(?Model $record, array $source = []): array
    {
        return method_exists($this, 'ajaxUploadValues') ? $this->ajaxUploadValues($record, $source) : [];
    }

    /** SEOの欄の$input。SeoFieldsを使っていなければ空 */
    private function seoFormValues(?Model $record, array $source = []): array
    {
        return method_exists($this, 'seoFieldValues') ? $this->seoFieldValues($record, $source) : [];
    }

    /** 子テーブルの項目の$input。ChildTablesを使っていなければ空 */
    private function groupFormValues(?Model $record, array $source = []): array
    {
        return method_exists($this, 'childTableValues') ? $this->childTableValues($record, $source) : [];
    }

    /**
     * 入力値から、$fieldNamesの列の値を取り出す（列 => 値）。コントローラーのsaveValues()で使う。
     * 送られてこなかった列はnullにする。チェックの無いチェックボックスのように、送られてこない項目も
     * DBの値を空にできるようにするため。
     */
    private function pickValues(array $validated, array $fieldNames): array
    {
        $values = [];
        foreach ($fieldNames as $field) {
            $values[$field] = $validated[$field] ?? null;
        }

        return $values;
    }

    /** 登録・更新の実行。新規登録はnew モデル()を、更新は対象のモデルを渡す */
    private function saveData(Model $record, Request $request): void
    {
        // 保存の前にもう一度検証する。新規登録なら確認画面と同じくrules()にnullを渡す
        $validated = $this->validatedInput($request, $record->exists ? $record : null);

        DB::transaction(function () use ($record, $request, $validated) {
            // 更新では、ほかの画面で先に保存されていないかを確かめる
            if ($record->exists) {
                $this->ensureFormNotChanged($record, $request->input());
            }

            $this->saveValidated($record, $validated, $request->all());
        });
    }

    /**
     * 検証済みの値を保存する。トランザクションは呼ぶ側で始めておく。
     * 画面からの保存とCSV取り込みの両方がここを通るので、保存の中身はどちらも同じになる。
     *
     * $input       アップロードの確定に渡す入力。画面からなら$request->all()
     * $fromImport  CSV取り込みから呼ぶときtrue。アップロードのファイル名を変えることを認める
     */
    private function saveValidated(Model $record, array $validated, array $input, bool $fromImport = false): void
    {
        // saveValues()が返した列だけを保存する
        $record->fill($this->saveValues($validated, $record));

        // 新規登録か更新かと、この保存で値が変わる列を控えておく。列の名前 => 変わる前の値
        $created = ! $record->exists;
        $changed = [];
        foreach (array_keys($record->getDirty()) as $field) {
            $changed[$field] = $record->getOriginal($field);
        }

        $record->save();

        // アップロードしたファイルを確定する。必ず保存の直後に行う。新規登録では保存先を決める
        // idが要り、更新ではエディタの画像の片付けに保存で変わる前の本文を使うため
        if (method_exists($this, 'commitUploads')) {
            $beforeUploads = $record->getRawOriginal();

            $this->commitUploads($record, $input, $fromImport);

            // アップロードの確定で変わった列も足す。確定は列ごとに保存し直すので、前後の値を比べて拾う
            foreach ($record->getRawOriginal() as $field => $value) {
                if ($value !== ($beforeUploads[$field] ?? null)) {
                    $changed[$field] ??= $beforeUploads[$field] ?? null;
                }
            }
        }

        // 子テーブルを、送られた行に揃える。親のidが要るので、アップロードの確定の後に行う
        if (method_exists($this, 'saveChildTables')) {
            $this->saveChildTables($record, $validated, $fromImport);
        }

        // SEOの欄。親のidが要るので、本体の保存の後に行う
        if (method_exists($this, 'saveSeoFields')) {
            $this->saveSeoFields($record, $validated, $fromImport);
        }

        // 新規登録では全部の列が対象なので、変わった列は持たない。更新では、保存のたびに変わる列などを除く
        $loggable = $created ? [] : OperationRecorder::loggableFields($record, array_keys($changed));
        $changed = array_intersect_key($changed, array_flip($loggable));

        // CSV取り込みでは、変わった列を渡さない。1件ずつのお知らせなどを出さないため
        $this->afterSave($record, $validated, $fromImport ? [] : $changed);

        // 操作ログ。列の名前だけを残し、値は残さない。
        // CSV取り込みは、取り込み全体で1行をCsvImportが書くので、1件ずつは書かない
        if (! $fromImport) {
            OperationRecorder::record($this->operationLogActionType($created), $record, array_keys($changed));
        }
    }

    /**
     * 削除の実行。関連データとアップロードを先に消してから本体を消す。
     * ファイルの実物は、トランザクションが確定した後に消える。
     * 論理削除のモデルは、子テーブル・SEOの欄・アップロードを残す。削除を取り消したときに元に戻すため
     */
    private function deleteData(Model $record): void
    {
        $softDelete = in_array(SoftDeletes::class, class_uses_recursive($record), true);

        DB::transaction(function () use ($record, $softDelete) {
            $this->beforeDelete($record);

            // 物理削除のときだけ、本体に付いているものを消す
            if (! $softDelete) {
                // 子テーブルの行とファイル。子テーブルが親を参照しているので、親より先に消す
                if (method_exists($this, 'deleteChildTables')) {
                    $this->deleteChildTables($record);
                }

                // SEOの欄の行
                if (method_exists($this, 'deleteSeoFields')) {
                    $this->deleteSeoFields($record);
                }

                // アップロードファイル
                if (method_exists($this, 'deleteAllUploads')) {
                    $this->deleteAllUploads($record);
                }
            }

            $record->delete();

            OperationRecorder::record(OperationLogAction::Delete, $record);
        });
    }

    // ---- 必要なときだけコントローラーで書き換える処理。ここでは何もしない ----

    /** 新規登録の初期値 */
    private function defaultValues(): array
    {
        return [];
    }

    /** 検証の後、確認画面と保存の前の整形 */
    private function prepareInput(array $validated): array
    {
        return $validated;
    }

    /**
     * 保存の直後の処理。$changedFieldsは、更新で値が変わった列の、列の名前 => 変わる前の値
     * （新規登録とCSV取り込みでは空）
     */
    private function afterSave(Model $record, array $validated, array $changedFields = []): void
    {
    }

    /** 操作ログに残す操作の種類。$createdは新規登録ならtrue */
    private function operationLogActionType(bool $created): OperationLogActionType
    {
        return $created ? OperationLogAction::Create : OperationLogAction::Update;
    }

    /** 削除の直前の処理 */
    private function beforeDelete(Model $record): void
    {
    }
}
