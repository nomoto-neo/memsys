<?php

namespace Neobit\Core\Security;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Models\BasicAuthUser;
use Neobit\Core\Operations\OperationRecorder;

/**
 * ベーシック認証。訪問者画面・管理画面と、設定で足した範囲のそれぞれに、Apacheのベーシック認証を掛けるかと、そのユーザーを別々に持つ。
 * 管理画面の「ベーシック認証」の画面（Neobit\Core\Http\Controllers\BasicAuthController）が使う。
 *
 * ■ 掛け方
 * 認証するのはApacheで、Laravelを通らないpublicの下のHTMLや画像にも掛かる。サーバーのVirtualHostに、
 * 範囲ごとに、目印のファイル（storage/app/basic_auth/site.on など）があるときだけ、その範囲の
 * .htpasswd（site.htpasswd など）で認証する決まりを書いておく。決まりはphp artisan neobit:basic-authが書き出す。
 * 画面からの操作は、目印のファイルを作る・消すことと、ユーザーから.htpasswdを書き直すことだけをする。Apacheの設定は変えない。
 * Webの側から変えられると、書き誤りや乗っ取りでサーバーの全体に響くため。
 *
 * ■ 範囲
 * 訪問者画面（site）と管理画面（admin）はいつもある。ほかは、設定のneobit.security.basic_auth_areasに書く。
 * 重なる範囲は、URLの長いほうの決まりを優先する。/docsに掛けると、訪問者画面のユーザーでは/docsを開けない。
 *
 * ■ 締め出さない
 * 範囲ごとに、ユーザーが0人のときは掛けられない。掛けている間は、最後のユーザーを削除できない。
 * パスワードを忘れて入れなくなったときは、サーバーで目印のファイルを消す（rm storage/app/basic_auth/admin.on）。
 */
final class BasicAuth
{
    // ---- ファイルの置き場所 ----

    /** 目印のファイルと.htpasswdを置くディレクトリ（storageの下） */
    private const DIRECTORY = 'app/basic_auth';

    // ---- 掛ける範囲 ----

    /** 設定で足す範囲の名前の形。ファイルの名前とAuthNameに使う。長さはbasic_auth_users.areaに合わせる */
    private const AREA_PATTERN = '/^[a-z][a-z0-9_]{0,9}\z/';

    /** 範囲のURLの形。前後の/は外してから見る。Apacheの決まりにそのまま書くので、使える文字を絞る */
    private const PATH_PATTERN = '#^[A-Za-z0-9._~-]+(/[A-Za-z0-9._~-]+)*\z#';

    // ---- VirtualHostの決まり ----

    /** 決まりが貼ってあるかを画面が見分けるために、決まりと一緒に書く環境変数の名前 */
    private const MARKER = 'NEOBIT_BASIC_AUTH';

    // ---- 入力の決まり ----

    /** ユーザー名の形。:はユーザー名とパスワードの区切りなので使えない。末尾は\zにして、改行を通さない */
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]{1,50}\z/';

    // ---- 範囲 ----

    /**
     * 掛けられる範囲の全部。訪問者画面、管理画面、設定に書いた順。
     * 設定の書き方が悪いときは例外にする。読み飛ばすと、その場所が守られていると思い込むため。
     *
     * @return array<string, array{label: string, path: string}> pathは掛けるURLの頭。前後の/は付けない。訪問者画面は空
     */
    public static function areas(): array
    {
        $adminPath = self::normalizePath(config('neobit.route.admin_path'), 'route.admin_path');
        $areas = [
            'site' => ['label' => '訪問者画面', 'path' => ''],
            'admin' => ['label' => '管理画面', 'path' => $adminPath],
        ];

        foreach ((array) config('neobit.security.basic_auth_areas') as $area => $item) {
            $name = "security.basic_auth_areasの「{$area}」";

            // 範囲の名前。siteとadminは、いつもある範囲と重なるので使えない
            if (preg_match(self::AREA_PATTERN, (string) $area) !== 1 || isset($areas[$area])) {
                throw new InvalidArgumentException("{$name}：範囲の名前は、英小文字で始まる10文字までの英小文字・数字・_で書いてください。siteとadminは使えません。");
            }

            // 画面に出す名前
            $label = is_array($item) ? ($item['label'] ?? null) : null;
            if (! is_string($label) || trim($label) === '') {
                throw new InvalidArgumentException("{$name}：labelに、画面に出す名前を書いてください。");
            }

            // 掛けるURL。.で始まる名前は、公開しないファイルの名前なので断る
            $path = self::normalizePath($item['path'] ?? null, $name.'のpath');
            if (str_contains('/'.$path, '/.')) {
                throw new InvalidArgumentException("{$name}：pathに、.で始まる名前は書けません。");
            }

            // 管理画面のURLと、その上と下。管理画面には「管理画面」の範囲だけを掛ける
            if (str_starts_with($path.'/', $adminPath.'/') || str_starts_with($adminPath.'/', $path.'/')) {
                throw new InvalidArgumentException("{$name}：pathに、管理画面のURL（{$adminPath}）と、その上と下は書けません。");
            }

            // 同じURLの範囲が2つあると、後ろのほうしか効かない
            if (in_array($path, array_column($areas, 'path'), true)) {
                throw new InvalidArgumentException("{$name}：pathが、ほかの範囲と同じです。");
            }

            $areas[$area] = ['label' => trim($label), 'path' => $path];
        }

        return $areas;
    }

    /** 設定に書いたURLの前後の/を外して返す。使えない文字があれば例外にする */
    private static function normalizePath(mixed $path, string $name): string
    {
        $path = is_string($path) ? trim($path, '/') : '';
        if (preg_match(self::PATH_PATTERN, $path) !== 1) {
            throw new InvalidArgumentException("{$name}：URLは、半角の英数字と - _ . ~ を / でつないで書いてください。*は使えません。");
        }

        return $path;
    }

    // ---- 今の状態 ----

    /** 範囲に掛けているか。目印のファイルがあるか */
    public static function isOn(string $area): bool
    {
        return is_file(self::path($area.'.on'));
    }

    /**
     * 範囲の決まりが、サーバーのVirtualHostに貼ってあるか。$serverは、Webの要求の$_SERVER。
     * 範囲の名前とURLの組で見る。設定のURLだけを変えて、決まりを貼り直していないときも気付けるようにするため。
     */
    public static function isInstalled(string $area, array $server): bool
    {
        return in_array(self::marker($area), explode(' ', (string) ($server[self::MARKER] ?? '')), true);
    }

    // ---- VirtualHostの決まり ----

    /**
     * サーバーのVirtualHostに貼る決まり。パスはこのサーバーのもの。
     * Apacheは後ろの<If>を優先するので、訪問者画面を先頭に、ほかをURLの短い順に並べて、狭い範囲を勝たせる。
     */
    public static function serverRules(): string
    {
        $areas = self::areas();
        uasort($areas, fn (array $a, array $b) => strlen($a['path']) <=> strlen($b['path']));

        $public = str_replace('\\', '/', public_path());
        $markers = implode(' ', array_map(self::marker(...), array_keys($areas)));
        $rules = <<<APACHE
        # 管理画面の「ベーシック認証」の決まり。php artisan neobit:basic-auth の出力。
        # HTTPSのVirtualHostに貼り、apachectl configtestで確かめてからApacheを読み直す。
        # 前に書いたベーシック認証の決まりは消して、丸ごと置き換える。残っていると、そちらが優先されることがある。
        # 今ある <Directory "{$public}"> の中に貼るときは、最初と最後のDirectoryの行を除く
        <Directory "{$public}">
            # 貼ってある範囲。管理画面が、貼り忘れを知らせるために読む
            SetEnv NEOBIT_BASIC_AUTH "{$markers}"

        APACHE;

        foreach ($areas as $area => $item) {
            // 画面に出す名前はコメントに書く。改行や行末の\があると、次の行の意味が変わるので空白にする
            $label = trim(preg_replace('/[\s\\\\]+/u', ' ', $item['label']));
            // ここではディレクトリを作らない。実行した人の持ち物になり、PHP-FPMが書けなくなるため
            $file = str_replace('\\', '/', storage_path(self::DIRECTORY.'/'.$area));

            if ($area === 'site') {
                // index.phpに内部リダイレクトした2回目の判断では掛けない。URLが/index.phpになり、掛けないURLに当たらなくなるため
                $label .= '。index.phpに内部リダイレクトした2回目の判断では掛けない';
                $condition = '-z %{ENV:REDIRECT_STATUS} && %{REQUEST_URI} !~ m#^/('.self::pattern(implode('|', self::openPaths())).')(/|$)#';
            } else {
                $condition = '%{REQUEST_URI} =~ m#^/'.self::pattern($item['path']).'(/|$)#';
            }

            // ブラウザはIDとパスワードをAuthNameごとに覚えるので、範囲ごとに分ける
            $authName = match ($area) {
                'site' => 'Restricted',
                'admin' => 'RestrictedAdmin',
                default => 'Restricted-'.$area,
            };

            $rules .= <<<APACHE

                # {$label}
                <If "-f '{$file}.on' && {$condition}">
                    AuthType Basic
                    AuthName "{$authName}"
                    AuthUserFile "{$file}.htpasswd"
                    Require valid-user
                </If>

            APACHE;
        }

        return $rules."</Directory>\n";
    }

    /** 範囲の決まりが貼ってあることの目印。「範囲=URL」。訪問者画面は、掛けないURLを並べる */
    private static function marker(string $area): string
    {
        $path = $area === 'site' ? implode(',', self::openPaths()) : self::areas()[$area]['path'];

        return $area.'='.$path;
    }

    /** 訪問者画面に掛けても、認証なしで開けるURLの頭。管理画面には「管理画面」の範囲を掛けるので、いつも入れる */
    public static function openPaths(): array
    {
        $paths = array_map(
            fn (mixed $path) => self::normalizePath($path, 'security.basic_auth_open_paths'),
            array_values((array) config('neobit.security.basic_auth_open_paths')),
        );

        return array_values(array_unique([...$paths, self::areas()['admin']['path']]));
    }

    /** URLを正規表現に書く形にする。使える文字を絞ってあるので、意味を持つ符号は.だけ */
    private static function pattern(string $path): string
    {
        return str_replace('.', '\.', $path);
    }

    // ---- 切り替え ----

    /** 範囲に掛けるかを保存する。保存できないときは、その理由を返す。保存したらnull。変わったら操作ログに残す */
    public static function save(string $area, bool $on): ?string
    {
        $label = self::areas()[$area]['label'];

        // ユーザーがいなければ掛けられない
        if ($on && ! BasicAuthUser::query()->where('area', $area)->exists()) {
            return 'ユーザーがいないので、ベーシック認証を掛けられません。先にユーザーを追加してください。';
        }

        // 掛ける前に、今のユーザーで.htpasswdを書き直しておく
        self::writeHtpasswd($area);

        $before = self::isOn($area);
        $flag = self::path($area.'.on');
        if ($on) {
            touch($flag);
        } elseif (is_file($flag)) {
            unlink($flag);
        }

        if ($before !== $on) {
            OperationRecorder::record(OperationLogAction::BasicAuthChange, detail: [
                'area' => $label.'：'.($on ? '掛ける' : '掛けない'),
            ]);
        }

        return null;
    }

    // ---- ユーザー ----

    /**
     * 範囲にユーザーを追加して、その範囲の.htpasswdを書き直す。パスワードはbcrypt（Apacheが読める$2y$）にする。
     * 画面の外から検証を通さずに呼ばれても.htpasswdを崩さないよう、ここでもユーザー名の形を確かめる
     */
    public static function addUser(string $area, string $username, string $password): BasicAuthUser
    {
        $label = self::areas()[$area]['label'];

        // 改行や:が入ると、.htpasswdに別の行を書き足せてしまうので断る
        $username = trim($username);
        if (preg_match(self::USERNAME_PATTERN, $username) !== 1) {
            throw new InvalidArgumentException('ベーシック認証のユーザー名の形が正しくありません：'.json_encode($username));
        }

        $user = DB::transaction(function () use ($area, $username, $password) {
            $user = BasicAuthUser::create([
                'area' => $area,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_BCRYPT),
            ]);
            self::writeHtpasswd($area);

            return $user;
        });

        OperationRecorder::record(OperationLogAction::BasicAuthUserAdd, detail: ['user' => $label.'：'.$username]);

        return $user;
    }

    /** ユーザーを削除して、その範囲の.htpasswdを書き直す。掛けている範囲の最後のユーザーを消すときは、消さずに理由を返す */
    public static function deleteUser(BasicAuthUser $user): ?string
    {
        $label = self::areas()[$user->area]['label'];

        if (self::isOn($user->area) && BasicAuthUser::query()->where('area', $user->area)->count() <= 1) {
            return 'ベーシック認証を掛けている間は、最後のユーザーを削除できません。';
        }

        DB::transaction(function () use ($user) {
            $user->delete();
            self::writeHtpasswd($user->area);
        });

        OperationRecorder::record(OperationLogAction::BasicAuthUserDelete, detail: ['user' => $label.'：'.$user->username]);

        return null;
    }

    // ---- ファイル ----

    /**
     * 範囲の今のユーザーで、その範囲の.htpasswdを書き直す。「ユーザー名:ハッシュ」を1行に1人。
     * 読んでいる途中のApacheが半端なファイルを読まないよう、隣に書いてから置き換える
     */
    private static function writeHtpasswd(string $area): void
    {
        $lines = BasicAuthUser::query()->where('area', $area)->orderBy('username')->get()
            ->map(fn (BasicAuthUser $user) => $user->username.':'.$user->password."\n")
            ->implode('');

        $path = self::path($area.'.htpasswd');
        file_put_contents($path.'.tmp', $lines, LOCK_EX);
        rename($path.'.tmp', $path);
    }

    /** ディレクトリの中のファイルのパス。ディレクトリが無ければ作る */
    private static function path(string $file): string
    {
        $directory = storage_path(self::DIRECTORY);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        return $directory.DIRECTORY_SEPARATOR.$file;
    }
}
