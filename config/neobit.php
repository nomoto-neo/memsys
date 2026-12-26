<?php

use App\Enums\AppOperationLogAction;
use App\Enums\AppOperationLogModel;
use App\Models\News;
use App\Models\Page;
use App\Models\Staff;
use App\Services\BulkMailCleanup;
use App\Services\InquiryCleanup;
use Neobit\Core\Enums\OperationLogAction;

/**
 * ネオビットフレームワークの設定のうち、このサイトで変える値だけを、機能ごとの節で書く。
 * 変えられる項目は、全部を既定の値のままコメントにして並べてある。変えるときは、変える項目の行のコメントを外す。配列の項目は、[ から ], までを外す。
 * 書いていないキーは、既定の値になる。節の中の配列は丸ごと置き換わるので、変えない要素も一緒に書く。
 * 項目の詳しい説明は、各節の頭に書いた vendor/neobit/core/config/neobit/ のファイルにある。
 *
 * このファイルは php artisan neobit:publish で写す。フレームワークを更新して見本が変わったとき、手を入れたこのファイルは
 * そのまま残し、新しい見本を config/neobit.php.pkgnew に置く。php artisan neobit:publish --diff で見比べて要るところを写し、
 * .pkgnew を消す（利用ガイドの vendor/neobit/core/docs/settings.md）。
 */
return [

    /** フレームワークの画面が継承する、アプリのレイアウト。既定と説明：vendor/neobit/core/config/neobit/layouts.php */
    'layouts' => [
        // 管理画面
        'admin' => 'layouts.admin',

        // 訪問者・会員の画面
        'app' => 'layouts.app',
    ],

    /** サイトの名前。既定と説明：vendor/neobit/core/config/neobit/site.php */
    'site' => [
        // 画面やメールに出すサイトの名前（.envのSITE_NAME）
        // 'name' => (string) env('SITE_NAME', ''),
    ],

    /** 管理画面のURL。既定と説明：vendor/neobit/core/config/neobit/route.php */
    'route' => [
        // 管理画面の頭のURL（先頭と末尾の/は付けない）。変えたら、php artisan neobit:basic-authの出力をApache設定に組み込み直す
        // 'admin_path' => 'app/admin',
    ],

    /** 入力欄の部品。既定と説明：vendor/neobit/core/config/neobit/form.php */
    'form' => [
        // 必須項目のマークのHTML。管理画面（admin）と訪問者向け（public）。required-markクラスは消さない
        // 'required_mark' => [
        //     'admin' => '<span class="text-danger required-mark">※必須</span>',
        //     'public' => '<span class="text-danger required-mark">※必須</span>',
        // ],
    ],

    /** ログイン。既定と説明：vendor/neobit/core/config/neobit/auth.php */
    'auth' => [
        // 古い方式のパスワードを計算するクラス。ログインする人の種類 => [クラス, …]。既存のシステムから会員を移すサイトだけ
        // 'legacy_passwords' => [],
    ],

    /** コード表。既定と説明：vendor/neobit/core/config/neobit/code_table.php */
    'code_table' => [
        // DBのコード表。コード名 => ['label' => 名前, 'fixed' => コード値を固定するか]
        'db' => [
            'gender' => ['label' => '性別', 'fixed' => true],
            'contact' => ['label' => '連絡方法', 'fixed' => false],
        ],

        // プログラムで作るコード表。コード名 => [クラス, 静的メソッドの名前]
        'method' => [
            // スタッフの氏名。過去のデータの名前を出す用で、削除したスタッフも含む
            'staff' => [Staff::class, 'nameOptions'],
            // 担当者を選ぶプルダウンの用。今いるスタッフだけ
            'active_staff' => [Staff::class, 'activeNameOptions'],
        ],

        // 列挙型のコード表を探す名前空間。末尾に \ を付ける
        // 'enum_namespaces' => [
        //     'App\\Enums\\',
        // ],
    ],

    /** 操作ログ。既定と説明：vendor/neobit/core/config/neobit/operation_log.php */
    'operation_log' => [
        // 操作の種類の列挙型。サイトの操作は、フレームワークの列挙型の後ろに並べる
        'actions' => [
            OperationLogAction::class,
            AppOperationLogAction::class,
        ],

        // 操作した人と対象の種類に、画面の名前を付ける列挙型
        'models' => [
            AppOperationLogModel::class,
        ],

        // 操作ログの画面のルート名。日々の報告のメールにURLを載せる。nullなら載せない
        'route' => 'admin.operation-logs.index',

        // 報告のメールの宛先（.envのOPERATION_REPORT_TO）。空なら送らない
        // 'report_to' => (string) env('OPERATION_REPORT_TO', ''),

        // 報告で「気になる点」に挙げる目安の数。0なら見ない
        // 'report_thresholds' => [
        //     'views_per_hour' => 50,
        //     'csv_downloads_per_day' => 5,
        //     'login_failures_per_day' => 10,
        // ],
    ],

    /** 接続元の制限と回数の制限。既定と説明：vendor/neobit/core/config/neobit/security.php */
    'security' => [
        // ログイン後の管理画面で、1人が1分に送れる回数。0なら制限しない
        // 'admin_requests_per_minute' => 120,

        // 上の回数を超えたときの案内の文。タグは書けない
        // 'admin_requests_exceeded_message' => '操作の回数が上限を超えました。1分ほど待ってから、もう一度お試しください。',

        // 存在しないURLへのアクセスが多いIPアドレスを、自動で止めるか。falseなら、管理画面からの登録だけ
        // 'ip_block_auto' => true,

        // 数える時間（分）
        // 'ip_block_watch_minutes' => 10,

        // その時間に、存在しないURLへのアクセス（404・405）が何回を超えたら止めるか
        // 'ip_block_watch_count' => 30,

        // 自動で止める時間（時間）
        // 'ip_block_hours' => 24,

        // 信頼するプロキシのIPアドレス（.envのTRUSTED_PROXIES）
        // 'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

        // メンテナンス中も訪問者画面を閲覧できるIPアドレス（.envのSITE_ALLOWED_IPS）
        // 'site_allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('SITE_ALLOWED_IPS', ''))))),

        // 管理画面を開けるIPアドレス（.envのADMIN_ALLOWED_IPS）
        // 'admin_allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),

        // メンテナンス中も通すURL。死活監視と、お知らせメールの配信停止。止めている間に届いたメールからも、停止できるようにするため
        'maintenance_open_paths' => [
            'up',
            'mail/unsubscribe',
        ],

        // ベーシック認証を、訪問者画面と管理画面のほかに掛けられる場所。範囲の名前 => ['label' => 画面に出す名前, 'path' => 掛けるURLの頭]。
        // 例：'docs' => ['label' => '資料ページ', 'path' => 'docs']
        // 足したり変えたりしたら、php artisan neobit:basic-authの出力をApache設定に組み込む
        // 'basic_auth_areas' => [],

        // 訪問者画面にベーシック認証を掛けても、認証なしで開けるURLの頭。死活監視・お知らせメールの配信停止・証明書の更新。
        // 変えたら、上と同じくApache設定も組み込み直す
        'basic_auth_open_paths' => [
            'up',
            'mail/unsubscribe',
            '.well-known',
        ],
    ],

    /** 改ざん監視。既定と説明：vendor/neobit/core/config/neobit/file_watch.php */
    'file_watch' => [
        // 鍵のファイル（プロジェクトの直下からのパス）。空なら監視しない
        // 'release_file' => '.version',

        // 知らせの宛先（カンマ区切り）。nullなら、エラーの通知と同じ宛先
        // 'to' => null,

        // 公開のアップロードの置き場所に、運用で置いてよい拡張子
        // 'public_upload_extra' => [],
    ],

    /** 検索エンジン向けの設定。既定と説明：vendor/neobit/core/config/neobit/seo.php */
    'seo' => [
        // タイトルの形。{title}はページのタイトル、{site}はサイト名
        // 'title_format' => '{title}｜{site}',

        // 記事の無いページの説明文。空なら出さない
        // 'description' => '',

        // 記事の本文から作る説明文の文字数
        // 'description_length' => 120,

        // 既定のシェアの画像（publicの下のパスかURL）。nullなら出さない
        // 'image_url' => null,

        // 構造化データの運営者の名前。空ならサイト名
        // 'organization_name' => '',

        // 構造化データの運営者のロゴ（publicの下のパスかURL）。nullなら出さない
        // 'organization_logo_url' => null,

        // 検索に出さないルートの名前。お問い合わせの完了の画面は、検索に出さない
        'noindex_routes' => ['contact.thanks'],

        // サイトマップに載せる、記事を持たないページのルートの名前。トップ・お知らせの一覧・お問い合わせ
        'sitemap_routes' => ['top', 'news.index', 'contact.create'],

        // サイトマップに載せる記事のモデル
        'sitemap_models' => [
            News::class,
            Page::class,
        ],

        // robots.txtで巡回させない場所。企業会員の画面・マイページは巡回させない。管理画面はURLを教えないよう書かない
        'robots_disallow' => ['/company', '/mypage'],

        // 管理画面の「SEO設定」に出すページ。ルート名 => 画面に出す名前
        'page_routes' => [
            'top' => 'トップページ',
            'news.index' => 'お知らせの一覧',
            'contact.create' => 'お問い合わせ',
            'newsletter.create' => 'メルマガの登録',
            'regist.create' => '会員登録',
        ],

        // 管理画面の「リダイレクト」で登録した移し方を当てるか
        'redirects' => true,
    ],

    /** 予定の処理の動かし方。既定と説明：vendor/neobit/core/config/neobit/schedule.php */
    'schedule' => [
        // サーバーでcronが動くか（.envのCRON_ENABLED）。falseなら、アクセスを契機に予定を動かす
        // 'cron_enabled' => env('CRON_ENABLED', true),
    ],

    /** アップロード。既定と説明：vendor/neobit/core/config/neobit/upload.php */
    'upload' => [
        // 画像の欄と、WYSIWYGの本文に入れる画像の種類
        // 'image_types' => ['jpg', 'jpeg', 'png', 'webp'],

        // 添付ファイルの欄の種類
        // 'attach_types' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'zip'],

        // 1ファイルの大きさの上限(KB)
        // 'max_kb' => 10240,

        // 画像1枚の画素数の上限
        // 'max_image_pixels' => 40_000_000,

        // 取り込むCSVファイルの大きさの上限(KB)
        // 'csv_max_kb' => 10240,

        // ファイルを置くディレクトリを決める規則のクラス。運用を始めてから変えてはいけない
        // 'directory_rule' => \Neobit\Core\Upload\DefaultUploadDirectory::class,
    ],

    /** 古いデータの片付け。既定と説明：vendor/neobit/core/config/neobit/cleanup.php */
    'cleanup' => [
        // 操作ログを残す日数。0なら操作ログを取らない
        // 'operation_log_days' => 365,

        // 送れなかったキューのジョブと、終わったジョブのバッチを残す日数
        // 'failed_job_days' => 7,

        // プロジェクトの片付け。名前 => ['run' => [クラス, メソッド], 'days' => 残す日数]
        'tasks' => [
            '保存期間を過ぎたお問い合わせ' => [
                'run' => [InquiryCleanup::class, 'deleteOld'],
                // nullなら、消さずに残し続ける。日数は、サイトの運用で決める
                'days' => null,
            ],
            '保存期間を過ぎた一斉メールの記録' => [
                'run' => [BulkMailCleanup::class, 'deleteOld'],
                // 送り終えてから数える。nullなら、消さずに残し続ける。日数は、サイトの運用で決める。送信の履歴の画面にも出る
                'days' => null,
            ],
        ],
    ],

    /**
     * 公開ディレクトリにWordPressを置き、決まったコーナーだけを受け持たせるときに書く。項目が1つでもあれば「WordPressを置く」とみなす。
     * 既定の値は無いので、置くときは全部の項目のコメントを外す。使い方は利用ガイドの vendor/neobit/core/docs/wordpress.md。
     */
    'wordpress' => [
        // WordPressに入口の見張りを掛ける段。サーバーで決まるので.envのWORDPRESS_GATEKEEPERに書く。
        // prepend（PHPのauto_prepend_file）かwp-config（wp-config.phpの頭のrequire）。空なら、WordPressが守られていないとしてcriticalのログを出す
        // 'gatekeeper' => env('WORDPRESS_GATEKEEPER'),

        // 管理画面とログインのURL。サイトの制限は掛けず、管理画面の制限を掛ける。
        // admin_paths・open_paths・hidden_pathsのURLは、先頭の/を付けずに書き、*で下を全部にする（サイトの制限を掛けないURLと同じ書き方）
        // 'admin_paths' => [
        //     'wp-admin',
        //     'wp-admin/*',
        //     'wp-login.php',
        // ],

        // いつも通すURL。サイトの制限も管理画面の制限も掛けず、止めているIPだけは止める
        // 'open_paths' => [
        //     'wp-admin/admin-ajax.php',
        //     'wp-cron.php',
        //     // 表のフォームの送り先にするプラグインがあるとき
        //     // 'wp-admin/admin-post.php',
        // ],

        // いつも404にするURL。使わない入口を、無いことにして隠す
        // 'hidden_paths' => [
        //     'xmlrpc.php',
        // ],

        // wp-config.phpの場所（プロジェクトの直下からのパス）。gatekeeperがwp-configのときに確かめる
        // 'wp_config' => 'wp-config.php',

        // WordPressのアップロードの置き場所（プロジェクトの直下からのパス）。改ざん監視は、storage/app/publicと同じく、
        // ファイルの種類（PHPと許可されていない拡張子）を確かめ、.htaccess・.user.iniだけを基準と比べる
        // 'upload_path' => 'public/wp-content/uploads',

        // 改ざん監視で何も見ない場所（プロジェクトの直下からのパス）。キャッシュのプラグインが書く場所など
        // 'watch_exclude' => [
        //     'public/wp-content/cache',
        // ],
    ],

];
