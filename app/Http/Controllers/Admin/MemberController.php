<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberCareer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Neobit\Core\Auth\PasswordChange;
use Neobit\Core\Crud\ChildTables;
use Neobit\Core\Crud\FormFlow;
use Neobit\Core\Crud\SearchableList;
use Neobit\Core\Csv\CsvDownload;
use Neobit\Core\Csv\CsvImport;
use Neobit\Core\Csv\CsvImportSettings;
use Neobit\Core\Enums\CsvEncoding;
use Neobit\Core\Enums\CsvImportMode;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Models\OperationLog;
use Neobit\Core\Operations\OperationRecorder;
use Neobit\Core\Pdf\PdfDownload;
use Neobit\Core\Pdf\SheetPaging;
use Neobit\Core\Rules\KatakanaRule;
use Neobit\Core\Rules\PhoneNumberRule;
use Neobit\Core\Upload\AjaxFileUpload;
use Neobit\Core\Upload\UploadType;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberController extends Controller
{
    // ---- 共通処理（トレイト） ----

    // 一覧・検索まわりの共通処理はSearchableListトレイトが提供する。
    // クラス側は必要な定数と searchRules() applyCustomSearch() だけ用意する。
    use SearchableList;

    // 入力→確認→保存の共通処理はFormFlowトレイトが提供する。
    // クラス側は rules() formValues() saveValues() と、必要なら afterSave() などを用意する。
    use FormFlow;

    // CSVダウンロードの共通処理はCsvDownloadトレイトが提供する。
    // クラス側は csvColumns() と、必要なら csvCustomColumn() を用意する。
    use CsvDownload;

    // CSV取り込みの共通処理はCsvImportトレイトが提供する（画面・確認・実行の入口もトレイト側）。
    // クラス側は csvImportSettings() を用意する。項目の定義はダウンロードと共通の csvColumns()。
    use CsvImport;

    // 顔写真のAjaxアップロード（入口のuploadAjaxFile()もトレイト側）。
    // クラス側は UPLOAD_FILES を用意し、rules()に ajaxUploadRules() を足す。
    use AjaxFileUpload;

    // 履歴書のPDF。クラス側は入口でdownloadPdf()を呼ぶだけ。
    use PdfDownload;

    // 経歴（学歴・職歴）の値の組み立て・保存・削除。クラス側は CHILD_TABLES を用意し、rules()に childTableRules() を足す。
    use ChildTables;

    // ---- 一覧・検索（SearchableList）の設定 ----

    /**
     * 一覧画面のルート名。セッションキー名の識別子としても使用。
     * 登録・更新・削除の後の戻り先（?back付きの一覧）にも使う。
     */
    private const INDEX_ROUTE = 'admin.members.index';

    /** フリーワード検索の検索対象とするカラムの一覧。 */
    private const FREE_WORD_COLUMNS = ['name', 'kana', 'staff_memo'];

    /** 管理メモに書ける文字数。 */
    private const STAFF_MEMO_MAX_LENGTH = 2000;

    /** 1ページの件数の選択肢（先頭が既定）。値が2つ以上あるので、一覧の検索のフォームで選べる */
    private const PER_PAGE_OPTIONS = [20, 50, 100];

    /** 一覧の並び順の選択肢。 */
    private const ORDER_OPTIONS = [
        'updated_desc' => [
            'label' => '更新日が新しい順',
            'orderBy' => [
                ['updated_at', 'desc'],
                ['id', 'desc'],
            ],
        ],
        'updated_asc' => [
            'label' => '更新日が古い順',
            'orderBy' => [
                ['updated_at', 'asc'],
                ['id', 'asc'],
            ],
        ],
    ];

    // ---- この会員の操作ログの設定 ----

    /** 1ページに表示する件数。 */
    private const OPERATION_LOGS_PER_PAGE = 50;

    // ---- アップロード（AjaxFileUpload）の設定 ----

    /**
     * フィールド名 => 横幅(px)。顔写真は非公開のフィールド（Member::PRIVATE_FILE_FIELDS）なので、
     * ログインした本人とスタッフだけが見られる場所に保存される。
     */
    private const UPLOAD_FILES = [
        'photo' => ['type' => UploadType::Image, 'width' => Member::PHOTO_WIDTH],
    ];

    // ---- 子テーブル（ChildTables）の設定 ----

    /**
     * 経歴（学歴・職歴）。子テーブル（Member::careers()）に画面の並びの順で持つ。書き方はChildTableDefinitions。
     * 最初から10枠を並べ、「経歴を追加」で20枠まで足せる。ほかから行を参照しないので、保存のたびに入れ直す
     */
    private const CHILD_TABLES = [
        'careers' => [
            'relation' => 'careers',
            'fields' => ['year', 'month', 'content'],
            'delete_insert' => true,
            'initial' => 10,
            'max' => 20,
        ],
    ];

    // ---- このコーナーの項目の定義 ----

    /**
     * 入力バリデーションルール
     * $memberは既存会員のインスタンス
     */
    private function rules(?Member $member): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'kana' => ['nullable', 'string', 'max:255', new KatakanaRule()],
            'email' => [
                'required', 'string', 'email', 'max:255',
                // 自idを除外してユニークであること
                Rule::unique(Member::class, 'email')->ignore($member?->id),
            ],
            'phone' => ['nullable', 'string', new PhoneNumberRule()],
            'birthday' => ['nullable', 'date'],
            'prefecture' => [
                'nullable', 'integer',
                // コードテーブルとの一致を確認
                Rule::in(code_keys('prefectures')),
            ],
            // お知らせメールを受け取るかどうか
            'notice_mail' => [
                'required', 'integer',
                // コードテーブルとの一致を確認
                Rule::in(code_keys('notice_mail')),
            ],
            // 管理メモ。会員には見せない、スタッフ用の欄
            'staff_memo' => ['nullable', 'string', 'max:'.self::STAFF_MEMO_MAX_LENGTH],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ] + MemberCareer::rules() + $this->ajaxUploadRules() + $this->childTableRules();
    }

    /** モデルの今の値から、_fields.blade.phpに渡す$inputを組み立てる（詳細・編集で使う）。 */
    private function formValues(Member $member): array
    {
        return [
            'name' => $member->name,
            'kana' => $member->kana,
            'email' => $member->email,
            'phone' => $member->phone,
            'birthday' => $member->birthday?->format('Y-m-d'),
            'prefecture' => $member->prefecture,
            'notice_mail' => $member->notice_mail,
            'staff_memo' => $member->staff_memo,
        ];
    }

    // ---- 一覧・検索 ----

    /**
     * 一覧・検索
     * 検索条件の復元、絞り込み、並び替え、ページネーションは SearchableList::listPageValues が行う
     */
    public function index(Request $request): View|RedirectResponse
    {
        // 一覧データの読み込みとページング
        $result = $this->listPageValues($request, Member::query());

        if ($result instanceof RedirectResponse) {
            // リダイレクトが要求された場合
            return $result;
        }

        // 一覧を表示
        return view('admin.members.index', [
            'records' => $result['records'],
            'filters' => $result['filters'],
            'orderOptions' => $result['orderOptions'],
            'selectedOrder' => $result['selectedOrder'],
            'perPageOptions' => $result['perPageOptions'],
            'selectedPerPage' => $result['selectedPerPage'],
        ]);
    }

    /**
     * 検索対象項目の検証ルール（SearchableListが要求する）。
     * integer・boolean・Rule::inのどれかがあれば完全一致、無ければ部分一致、配列ならIN()条件
     */
    private function searchRules(): array
    {
        return [
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'prefecture' => ['nullable', 'array'],
            'prefecture.*' => [
                'integer',
                // コードテーブルとの一致を確認
                Rule::in(code_keys('prefectures')),
            ],
            // 一斉メールの宛先のCSVを作るときに、「受け取る」の会員だけに絞るのに使う
            'notice_mail' => [
                'nullable', 'integer',
                Rule::in(code_keys('notice_mail')),
            ],
        ];
    }

    /**
     * イレギュラーな検索条件の追加処理
     * DB項目と単純に比較できないものは先にここでwhere条件を追加し、処理済み(true)を返す。
     */
    private function applyCustomSearch(Builder $query, string $key, mixed $value): bool
    {
        return false;
    }

    // ---- CSVダウンロード ----

    /** CSVダウンロード（一覧の今の検索条件・並び順で全件） */
    public function csv(): StreamedResponse
    {
        return $this->downloadCsv(
            query: Member::query()->with('editorStaff'),
            name: '会員一覧',
            encoding: CsvEncoding::Utf8Bom,
            header: true,
            escapeFormula: true,
        );
    }

    /** CSVに出す項目。見出し => 値の場所（書き方はNeobit\Core\Csv\CsvDownload参照） */
    private function csvColumns(): array
    {
        $prefectures = code_table('prefectures');

        return [
            '会員ID' => 'id',
            'お名前' => 'name',
            'フリガナ' => 'kana',
            'メールアドレス' => 'email',
            '電話番号' => 'phone',
            '生年月日' => 'birthday|date:Y/m/d',
            '年齢' => '@age',
            '都道府県' => ['prefecture', $prefectures],
            'お知らせメール' => ['notice_mail', code_table('notice_mail')],
            '管理メモ' => 'staff_memo',
            '登録日時' => 'created_at|date:Y/m/d H:i',
            // 取り込みのとき、ダウンロードした後に画面から変更された行を見分けるのに使う
            '更新日時' => 'updated_at|date:Y/m/d H:i:s',
            '最終更新者' => 'editorStaff.name',
            // 都道府県ごとの人数を集計しやすいよう、47都道府県の列に横展開する
            '都道府県:*' => ['prefecture', $prefectures],
        ];
    }

    /** csvColumns()で「@名前」と書いた項目の値 */
    private function csvCustomColumn(string $key, Member $member): mixed
    {
        return match ($key) {
            // 生年月日から、今日時点の満年齢
            'age' => $member->birthday?->age,
        };
    }

    // ---- CSV取り込み ----

    /**
     * CSV取り込みの設定（書き方はNeobit\Core\Csv\CsvImportSettings参照）。
     * 会員の登録は本人が行うので、取り込みは更新だけ（追加はしない）。
     */
    private function csvImportSettings(): CsvImportSettings
    {
        return new CsvImportSettings(
            query: Member::query(),
            name: '会員一覧',
            labelColumn: 'お名前',
            route: 'admin.members.csv-import',
            mode: CsvImportMode::Save,
            encoding: null,
            header: true,
            escapeFormula: true,
            allowInsert: false,
            maxRows: null,
        );
    }

    // ---- 詳細・編集 ----

    /** 詳細画面の表示 */
    public function show(Member $member): View
    {
        // 個人情報を持つコーナーなので、詳細を開いたことを操作ログに残す
        OperationRecorder::record(OperationLogAction::View, $member);

        // 詳細画面にフォームの送信は無いが、_fields.blade.phpに渡す値は$input
        return view('admin.members.show', [
            'member' => $member,
            'input' => $this->inputPageValues($member),
        ]);
    }

    /** 編集フォームの表示 */
    public function edit(Member $member): View
    {
        // old() があればそちらを優先（パスワードは再表示しないので外す）
        $input = $this->inputPageValues($member, Arr::except(old(), ['password', 'password_confirmation']));

        return view('admin.members.edit', [
            'member' => $member,
            'input' => $input,
            'required' => $this->requiredFields($member),
        ]);
    }

    /** 確認画面の表示 */
    public function confirmForUpdate(Request $request, Member $member): View
    {
        // password_confirmationはrules()に無いので、hiddenで持ち回れるように足しておく
        $input = $this->confirmPageValues($request, $member)
            + ['password_confirmation' => (string) $request->input('password_confirmation')];

        return view('admin.members.confirm', [
            'member' => $member,
            'input' => $input,
        ]);
    }

    /** 確認画面からの「戻る」 */
    public function backToEdit(Request $request, Member $member): RedirectResponse
    {
        return redirect()->route('admin.members.edit', $member)
            ->withInput($request->except('_token'));
    }

    /** 更新の実行 */
    public function update(Request $request, Member $member): RedirectResponse
    {
        $this->saveData($member, $request);

        return redirect()->to(route(self::INDEX_ROUTE, ['back']).'#id'.$member->id)
            ->with('status', '会員情報を更新しました。');
    }

    // ---- この会員の操作ログ ----

    /**
     * この会員を対象にした操作と、この会員が行った操作を、新しい順に出す。
     * 問い合わせに答えるのに使う。操作ログの一覧と同じく、管理者だけが開ける（routes/admin.phpのacl.manager）。
     */
    public function operationLogs(Member $member): View
    {
        $type = $member->getMorphClass();

        $logs = OperationLog::query()
            ->where(fn (Builder $query) => $query->where('target_type', $type)->where('target_id', $member->id))
            ->orWhere(fn (Builder $query) => $query->where('operator_type', $type)->where('operator_id', $member->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::OPERATION_LOGS_PER_PAGE);

        return view('admin.members.operation_logs', [
            'member' => $member,
            'logs' => $logs,
            'names' => OperationLog::modelNames($logs),
            'related' => OperationLog::relatedRecords($logs),
        ]);
    }

    // ---- 履歴書のPDF ----

    /**
     * 2段階認証（認証アプリ）の登録解除。スマートフォンの紛失などで本人がログインできなく
     * なったときに、スタッフが代わりに行う。次のログインで、QRコードの登録からやり直しになる。
     * バックアップコード・信頼済み端末・パスキーも無効になる（Neobit\Core\Auth\HasTwoFactor）。
     */
    public function resetTwoFactor(Member $member): RedirectResponse
    {
        DB::transaction(function () use ($member) {
            $member->resetTwoFactor();

            OperationRecorder::record(OperationLogAction::TwoFactorReset, $member);
        });

        return redirect()->route('admin.members.show', $member)
            ->with('status', '2段階認証の登録を解除しました。次回ログイン時にQRコードから登録し直せます。');
    }

    /** 履歴書のPDFをブラウザの中で開く（マイページのMypageController::resume()と同じPDF） */
    public function resume(Member $member): Response
    {
        OperationRecorder::record(OperationLogAction::Pdf, $member, detail: ['name' => '履歴書']);

        return $this->downloadPdf(
            view: 'pdf.resume',
            data: ['member' => $member],
            name: '履歴書_'.$member->name,
            images: [
                // 顔写真は、履歴書の写真の大きさ（横3:縦4）に切り抜いて貼る
                'photo' => [
                    'path' => $member->photo_path,
                    'aspect' => Member::PHOTO_ASPECT,
                ],
            ],
            paper: 'A4',
            orientation: 'P',
            inline: true,
        );
    }

    /** 定型紙（厚生労働省の履歴書様式例）に会員の情報を載せた履歴書のPDFを、ブラウザの中で開く */
    public function resumeOnSheet(Member $member): Response
    {
        OperationRecorder::record(OperationLogAction::Pdf, $member, detail: ['name' => '履歴書（定型紙）']);

        return $this->downloadPdfOnSheet(
            sheet: resource_path('pdf-sheets/resume_a4.pdf'),
            sheetPaging: SheetPaging::Once,
            view: 'pdf.resume_on_sheet',
            data: ['member' => $member],
            name: '履歴書_'.$member->name,
            images: [
                // 顔写真は、用紙の写真の枠の大きさ（横3:縦4）に切り抜いて貼る
                'photo' => [
                    'path' => $member->photo_path,
                    'aspect' => Member::PHOTO_ASPECT,
                ],
            ],
            inline: true,
        );
    }

    // ---- 保存・削除処理の補助（FormFlow） ----

    /**
     * 保存する値（t_membersの列 => 値）。ここで返した列だけを保存する。
     * ここから外した列は、更新ではDBの今の値がそのまま残る（NULLにするのとは違う）。
     */
    private function saveValues(array $validated, Member $member): array
    {
        // 入力値をそのまま保存する列。送られてこなかった列は null になる
        $saveFieldNames = ['name', 'kana', 'email', 'phone', 'birthday', 'prefecture', 'notice_mail', 'staff_memo'];

        $values = $this->pickValues($validated, $saveFieldNames);

        // 最後に更新した操作者（スタッフ）
        $values['staff_id'] = Auth::guard('admin')->id();

        // パスワードは入力があったときだけハッシュ変換して保存する
        if (! empty($validated['password'])) {
            $values['password'] = Hash::make($validated['password']);
        }

        return $values;
    }

    /** 保存の直後の処理。 */
    private function afterSave(Member $member, array $validated): void
    {
        if ($member->wasChanged('password')) {
            // パスワードが変わったら、信頼済み端末とパスキーを無効にし、会員へ
            // お知らせのメールを送る（Neobit\Core\Auth\PasswordChange参照）。
            PasswordChange::resetAndNotify($member, changedBy: Auth::guard('admin')->user());
        }
    }
}
