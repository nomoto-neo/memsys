<?php

/*
 * 画面やコントローラーから短く呼ぶためのヘルパー関数。
 * 中身の多くは、Neobit\Core\の共通部品を呼ぶだけ。
 */

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Neobit\Core\Code\CodeTable;
use Neobit\Core\Seo\Seo;
use Neobit\Core\Upload\HtmlSanitizer;
use Neobit\Core\Upload\UploadFieldDefinitions;
use Neobit\Core\Upload\UploadFilePath;

if (! function_exists('code_table')) {
    // コード表を、値と名称の配列で返す。プルダウンの選択肢やCSVに使う。
    // 列挙型・CSV・DBのどこにあるコード表でも、同じように呼べる（Neobit\Core\Code\CodeTable）。
    function code_table(string $codeName): array
    {
        return CodeTable::get($codeName);
    }
}

if (! function_exists('code_keys')) {
    // コード表の値だけの配列。検証のRule::in(code_keys('prefectures'))などに使う。
    function code_keys(string $codeName): array
    {
        return array_keys(CodeTable::get($codeName));
    }
}

if (! function_exists('code_label')) {
    /**
     * コード表で、値に対応する名称を返す。画面の表示に使う。
     * 値が空か、コード表に無い値なら$defaultを返す。列挙型の値をそのまま渡してもよい。
     *
     * チェックボックスのように複数選ばれた値は、配列で渡す。名称を$separatorでつなげて返す。
     * コード表に無い値は飛ばし、名称が1つも無ければ$defaultを返す。
     *
     *   code_label('prefectures', $member->prefecture, '（未設定）')
     *   code_label('prefectures', $row->area_prefs, '（未設定）')        東京都、神奈川県
     *   code_label('prefectures', $row->area_prefs, '（未設定）', '/')   東京都/神奈川県
     */
    function code_label(string $codeName, mixed $value, string $default = '', string $separator = '、'): string
    {
        $table = CodeTable::get($codeName);
        $labels = [];

        // 1つの値も配列にして、同じ流れで名称に変える
        foreach (is_array($value) ? $value : [$value] as $one) {
            // 列挙型なら、その値で探す
            if ($one instanceof BackedEnum) {
                $one = $one->value;
            }

            // 空の値や、コード表に無い値は飛ばす
            if ((! is_int($one) && ! is_string($one)) || ! array_key_exists($one, $table)) {
                continue;
            }

            // 2階層のコード表の見出しは、名称ではないので飛ばす
            if (is_string($table[$one])) {
                $labels[] = $table[$one];
            }
        }

        if ($labels === []) {
            return $default;
        }

        return implode($separator, $labels);
    }
}

if (! function_exists('code_options')) {
    /**
     * プルダウンの<option>を並べたHTMLを返す。$selectedと同じ値のものにselectedを付ける。
     * 複数選べるプルダウンなら、$selectedに配列を渡す。
     * 先頭の「選択してください」は、画面に書く。エスケープは済んでいるので、{{ }}で出す。
     *
     *   <select name="prefecture" class="form-select">
     *       <option value="">選択してください</option>
     *       {{ code_options('prefectures', $input['prefecture']) }}
     *   </select>
     *
     * $optionsには、コード表の名前か、値 => 名称の配列を渡す。配列の値がさらに配列なら、
     * そのキーを見出しにした<optgroup>にまとめる。地域ごとに分けた都道府県のような、
     * 2階層の選択肢に使う。code/のCSVに[東北]のような見出しの行を書いたコード表も、
     * 名前を渡すだけで同じ形になる（Neobit\Core\Code\CodeTableの「2階層のCSV」）。
     *
     *   code_options('pref_area', $input['pref'])
     *   code_options(['東北' => [2 => '青森県', 3 => '岩手県'], '関東' => [13 => '東京都']], $input['pref'])
     */
    function code_options(string|array $options, mixed $selected = null): HtmlString
    {
        if (is_string($options)) {
            $options = CodeTable::get($options);
        }

        $option = fn (int|string $value, mixed $label): string => '<option value="'.e($value).'"'
            .(is_match($selected, $value) ? ' selected' : '').'>'.e($label).'</option>';

        $lines = [];

        foreach ($options as $value => $label) {
            // 値 => 名称の、ふつうの選択肢
            if (! is_array($label)) {
                $lines[] = $option($value, $label);

                continue;
            }

            // 見出し => [値 => 名称, …]の、まとまりのある選択肢
            $lines[] = '<optgroup label="'.e($value).'">';
            foreach ($label as $childValue => $childLabel) {
                $lines[] = $option($childValue, $childLabel);
            }
            $lines[] = '</optgroup>';
        }

        return new HtmlString(implode("\n", $lines));
    }
}

if (! function_exists('is_match')) {
    /**
     * 入力値が、選択肢の値に当たっているかを返す。チェックボックス・ラジオ・プルダウンの
     * 「選ばれているか」を、@checked()・@selected()に渡すのに使う。
     * 入力値が1つなら同じ値か、配列ならその中にあるかを見る。フォームから届いた文字の'1'と、
     * コード表の数値の1は、同じ値として扱う。入力値が空なら当たらない。
     *
     *   <input type="checkbox" name="hobby[]" value="{{ $k }}" @checked(is_match($input['hobby'], $k))>
     *   <option value="{{ $k }}" @selected(is_match($input['prefecture'], $k))>{{ $name }}</option>
     */
    function is_match(mixed $value, mixed $key): bool
    {
        // 列挙型は、その値で比べる
        $normalize = fn (mixed $v): ?string => match (true) {
            $v instanceof BackedEnum => (string) $v->value,
            is_bool($v) => $v ? '1' : '0',
            is_scalar($v) => (string) $v,
            default => null,
        };

        $key = $normalize($key);

        if ($key === null) {
            return false;
        }

        // 入力値が配列なら、その中にあるか
        if (is_array($value)) {
            return in_array($key, array_map($normalize, $value), true);
        }

        $value = $normalize($value);

        // 入力値が空なら当たらない。値の無い項目で、値が空の選択肢が選ばれた扱いにならないように
        return $value !== null && $value !== '' && $value === $key;
    }
}

if (! function_exists('safe_html')) {
    /**
     * エディターで入力されたHTMLを、許可したタグと属性だけに絞って返す。
     * エスケープせずに{!! !!}で出すHTMLは、必ずこれを通す。nullならnullを返す。
     * 許可しているタグは、Neobit\Core\Upload\HtmlSanitizerを参照。
     *
     *   {!! safe_html($news->body) !!}
     */
    function safe_html(?string $html): ?string
    {
        return HtmlSanitizer::clean($html);
    }
}

if (! function_exists('upload_input_value')) {
    /**
     * アップロード欄のhiddenの値を、$inputから1つ取り出す。見つからないか、形が合わなければnull。
     * $idxがnullなら単数のフィールド、整数なら子テーブルの$idx番目の行。
     *
     * 組の1行目は添え字が0なので、$idxは=== nullで判定する。
     * また、hiddenが書き換えられて配列のはずの値が文字列で届いても、1文字目を取り出して
     * しまわないよう、配列かどうかを必ず確かめる。この2つを呼ぶ側に書かせないための関数。
     */
    function upload_input_value(array $input, string $key, ?int $idx = null): ?string
    {
        $value = $input[$key] ?? null;

        // 組の中の欄なら、その行の値（配列でなければnull）
        if ($idx !== null) {
            $value = is_array($value) ? ($value[$idx] ?? null) : null;
        }

        return is_scalar($value) ? (string) $value : null;
    }
}

if (! function_exists('upload_preview_url')) {
    /**
     * アップロード欄に出すプレビューのURLを、$inputの値から求める。$idxの意味は
     * upload_input_value()と同じ。$modelはファイルを持つレコードで、新規登録ではnull。
     * 子テーブルの中の欄でも、$modelには親のレコードを渡す。
     *
     *   upload_preview_url($model, $input, 'list_image')
     *   upload_preview_url($model, $input, 'attach_file', $i)
     *
     * 入力値から求まる表示用の値なので、$inputには入れず、画面からこれを呼ぶ。
     * $inputには送信する項目だけを入れる決まりのため。
     */
    function upload_preview_url(?Model $model, array $input, string $field, ?int $idx = null): ?string
    {
        return UploadFilePath::previewUrl(
            $model,
            $field,
            upload_input_value($input, $field, $idx),
            upload_input_value($input, "{$field}_tmp", $idx),
            upload_input_value($input, "{$field}_del", $idx) === '1',
        );
    }
}

if (! function_exists('seo')) {
    /**
     * 今のページのSEOの値を1つ返す。$keyは'title'・'description'・'image'・'url'・'canonical'・'type'・'site_name'・'robots'・'site_verification'。
     * canonicalは、?の後ろを除いたURL（?page=だけは残す）。robotsは、検索に出さないページなら'noindex'、そうでなければ空。
     * 記事の詳細の画面でコントローラーがSeo::for($news)を呼んでいればその記事から、呼んでいなければ、
     * 管理画面の「SEO設定」のページごとの値、画面の@section('title')、サイトの既定（「SEO設定」とconfig/neobit.phpのseo）から決まる（Neobit\Core\Seo\Seo）。
     * site_verificationは、「SEO設定」で入れたGoogle Search Consoleの確認タグのcontentの値。無ければ空。
     *
     *   <meta name="description" content="{{ seo('description') }}">
     *
     * 訪問者の側の画面の<head>には、普段はneobit::_seo_headを置く。並べ方を変えたいときは、このヘルパーで自分で書く。
     * 知らない名前を渡したときは、書き間違いなので例外にする。
     */
    function seo(string $key): string
    {
        return app(Seo::class)->value($key);
    }
}

if (! function_exists('upload_field')) {
    /**
     * 今の画面のコントローラーのアップロードの欄の定義（UPLOAD_FILES・WYSIWYG_IMAGE_FIELDS）から、
     * 欄の項目を1つ返す。$keyは'type'（UploadType）・'width'（縮小する横幅）・'required'（必須か）・'multiple'（ファイルをまとめて選べるか）。
     * 添付ファイルのwidthはnull。組の中の欄は、画面から送る名前（attach_file）で渡す。
     *
     *   upload_field('list_image', 'width')   // 800
     *   upload_field('attach_file', 'multiple')  // true
     *
     * アップロードの部品（_ajax_upload_block）が、欄の種類や横幅を知るのに使う。
     * 画面にも同じ定義を書かせず、コントローラーの1か所で済ませるため。そのため、部品はその欄を定義した
     * コントローラーの画面で使う。定義に無い欄や項目を渡したときは、書き間違いなので例外にする。
     */
    function upload_field(string $field, string $key): mixed
    {
        $controllerClass = request()->route()?->getControllerClass();
        $definition = $controllerClass !== null ? UploadFieldDefinitions::find($controllerClass, $field) : null;

        if ($definition === null) {
            throw new LogicException("アップロードの欄「{$field}」が、今の画面のコントローラー（{$controllerClass}）のUPLOAD_FILESにありません。");
        }

        if (! in_array($key, ['type', 'width', 'required', 'multiple'], true)) {
            throw new LogicException("upload_field()の2つ目には、'type'・'width'・'required'・'multiple'のどれかを渡してください：{$key}");
        }

        return $definition[$key];
    }
}

if (! function_exists('required_mark')) {
    /**
     * 項目名の横に付ける必須マークのHTML。マークは、管理画面用と訪問者向けの画面用を
     * config/neobit.phpのformの節で別々に決めている。どちらを使うかは、今の画面のルート名が
     * admin.で始まるかで決め、違う方を使いたいときだけ$areaで指定する。
     *
     * ふつうはrules()からrequired_fields()で組み立てる。画面に直接書くのは、
     * rules()と連動させない画面（比較用の/contact2など）だけ。
     */
    function required_mark(?string $area = null): string
    {
        // 指定が無ければ、管理画面か訪問者向けかを、今のルート名で決める
        $area ??= request()->routeIs('admin.*') ? 'admin' : 'public';

        return config("neobit.form.required_mark.{$area}", '');
    }
}

if (! function_exists('required_fields')) {
    /**
     * 検証ルールから、画面に渡す必須マークの配列を作る。ルールに'required'がある項目は
     * 必須マーク、無い項目は空文字。画面では{!! $required['項目名'] ?? '' !!}で出す。
     *
     * $alsoRequiredには、'required'は無いが必須にしたい項目を渡す。password_confirmationや、
     * acceptedルールの同意のチェックなど。
     * ルールは配列で書く前提で、'required'という文字列だけを見る。required_ifのような
     * 条件付きの必須は拾わないので、必要なら$alsoRequiredで足す。
     */
    function required_fields(array $rules, array $alsoRequired = []): array
    {
        $mark = required_mark();

        // ルールに'required'がある項目に、必須マークを付ける
        $required = [];
        foreach ($rules as $field => $fieldRules) {
            $required[$field] = in_array('required', (array) $fieldRules, true) ? $mark : '';
        }

        // ルールには無いが必須にしたい項目にも付ける
        foreach ($alsoRequired as $field) {
            $required[$field] = $mark;
        }

        return $required;
    }
}

if (! function_exists('asset_ts')) {
    /**
     * 公開ディレクトリに置いたファイルのURLに、更新日時（?ts=）を付けて返す。デザイナーが置くサイトのCSS・JSのように、
     * ビルドせずに使うファイルを読み込むときに使う。ファイルを差し替えるとURLが変わるので、ブラウザが古いものを
     * 使い続けない。ファイルが無ければ、更新日時を付けずに返す。
     * URLはasset()で作るので、サイトをサブディレクトリに置いたときもリンクが切れない。
     *
     *   <link href="{{ asset_ts('css/site.css') }}" rel="stylesheet">
     */
    function asset_ts(string $path): string
    {
        $file = public_path($path);

        // ファイルが無ければ、asset()と同じURL
        if (! is_file($file)) {
            return asset($path);
        }

        return asset($path).'?ts='.filemtime($file);
    }
}
