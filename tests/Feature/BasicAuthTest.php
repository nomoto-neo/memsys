<?php

namespace Tests\Feature;

use App\Enums\StaffAcl;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Models\BasicAuthUser;
use Neobit\Core\Models\OperationLog;
use Neobit\Core\Security\BasicAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ベーシック認証（Neobit\Core\Security\BasicAuth・Neobit\Core\Http\Controllers\BasicAuthController）。
 * 管理画面から、範囲（訪問者画面・管理画面と、設定で足した範囲）ごとに、目印のファイルを作る・消すことと、ユーザーから.htpasswdを
 * 書き直すこと。Apacheの設定に組み込む決まりを書き出すこと。認証そのものはApacheが行う。
 */
class BasicAuthTest extends TestCase
{
    use RefreshDatabase;

    /** テストのあいだのstorage。手元のstorageに目印のファイルを残さないため */
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'basic-auth-test-'.uniqid();
        File::ensureDirectoryExists($this->storage);
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    private function manager(StaffAcl $acl = StaffAcl::Manager): Staff
    {
        return Staff::create([
            'name' => '管理 花子',
            'login_id' => 'hanako',
            'email' => 'hanako@example.com',
            'password' => Hash::make('staff-password'),
            'acl' => $acl,
        ]);
    }

    /** storage/app/basic_auth の中のファイルのパス */
    private function file(string $name): string
    {
        return $this->storage.'/app/basic_auth/'.$name;
    }

    /** .htpasswdの行。ユーザー名 => ハッシュ */
    private function htpasswd(string $area): array
    {
        $lines = array_filter(explode("\n", (string) file_get_contents($this->file($area.'.htpasswd'))));

        return collect($lines)->mapWithKeys(fn (string $line) => [explode(':', $line, 2)[0] => explode(':', $line, 2)[1]])->all();
    }

    public function test_each_area_has_its_own_users_and_switch(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager, 'admin')->get(route('admin.basic-auth.index'))->assertOk()->assertSee('訪問者画面')->assertSee('管理画面');

        // ユーザーがいなければ掛けられない。エラーは、その範囲の入れ物に入る
        $this->actingAs($manager, 'admin')
            ->patch(route('admin.basic-auth.update', 'site'), ['on' => '1'])
            ->assertSessionHasErrorsIn('site', ['on' => 'ユーザーがいないので、ベーシック認証を掛けられません。先にユーザーを追加してください。']);
        $this->assertFileDoesNotExist($this->file('site.on'));

        // 範囲ごとにユーザーを追加すると、その範囲の.htpasswdにbcryptのハッシュで書く
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'site'), ['area' => 'site', 'username' => 'guest', 'password' => 'guest-pass'])
            ->assertRedirect(route('admin.basic-auth.index'));
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'admin'), ['area' => 'admin', 'username' => 'staff', 'password' => 'staff-pass'])
            ->assertRedirect(route('admin.basic-auth.index'));

        $site = $this->htpasswd('site');
        $admin = $this->htpasswd('admin');
        $this->assertSame(['guest'], array_keys($site));
        $this->assertSame(['staff'], array_keys($admin));
        $this->assertStringStartsWith('$2y$', $site['guest']);
        $this->assertTrue(password_verify('guest-pass', $site['guest']));
        $this->assertTrue(password_verify('staff-pass', $admin['staff']));

        // 訪問者画面にだけ掛ける
        $this->actingAs($manager, 'admin')->patch(route('admin.basic-auth.update', 'site'), ['on' => '1'])->assertSessionHas('status');
        $this->assertFileExists($this->file('site.on'));
        $this->assertFileDoesNotExist($this->file('admin.on'));

        // 掛けている範囲の最後のユーザーは削除できない。掛けていない範囲は削除できる
        $guest = BasicAuthUser::where('area', 'site')->firstOrFail();
        $this->actingAs($manager, 'admin')
            ->delete(route('admin.basic-auth.destroy', $guest))
            ->assertSessionHas('error', 'ベーシック認証を掛けている間は、最後のユーザーを削除できません。');
        $staff = BasicAuthUser::where('area', 'admin')->firstOrFail();
        $this->actingAs($manager, 'admin')->delete(route('admin.basic-auth.destroy', $staff))->assertSessionHas('status');
        $this->assertSame([], $this->htpasswd('admin'));

        // 外すと、目印のファイルを消し、最後のユーザーも削除できる
        $this->actingAs($manager, 'admin')->patch(route('admin.basic-auth.update', 'site'), ['on' => '0']);
        $this->assertFileDoesNotExist($this->file('site.on'));
        $this->actingAs($manager, 'admin')->delete(route('admin.basic-auth.destroy', $guest))->assertSessionHas('status');
        $this->assertSame([], $this->htpasswd('site'));

        // 操作ログ。範囲とユーザー名を残し、パスワードは残さない
        $logs = OperationLog::orderBy('id')->get()->filter(fn (OperationLog $log) => str_starts_with($log->action->value, 'basic_auth'))->values();
        $this->assertSame(
            ['basic_auth_user_add', 'basic_auth_user_add', 'basic_auth_change', 'basic_auth_user_delete', 'basic_auth_change', 'basic_auth_user_delete'],
            $logs->map(fn (OperationLog $log) => $log->action->value)->all(),
        );
        $this->assertSame(OperationLogAction::BasicAuthUserAdd, $logs->first()->action);
        $this->assertStringContainsString('訪問者画面：guest', json_encode($logs->first()->detail, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('guest-pass', OperationLog::query()->get()->toJson());
    }

    public function test_wrong_users_are_rejected(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager, 'admin')->post(route('admin.basic-auth.store', 'site'), ['username' => 'staff', 'password' => 'secret-pass']);

        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'site'), ['username' => 'sta:ff', 'password' => 'secret-pass'])
            ->assertSessionHasErrorsIn('site', ['username' => 'ユーザー名は、半角の英数字と - _ . で入力してください。']);
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'site'), ['username' => 'staff', 'password' => 'secret-pass'])
            ->assertSessionHasErrorsIn('site', ['username' => 'このユーザー名は、もう登録されています。']);
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'site'), ['username' => 'other', 'password' => 'short'])
            ->assertSessionHasErrorsIn('site', 'password');

        // 範囲が違えば同じユーザー名でもよい。大文字と小文字は別のユーザー
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'admin'), ['username' => 'staff', 'password' => 'secret-pass'])
            ->assertSessionHasNoErrors();
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'site'), ['username' => 'Staff', 'password' => 'secret-pass'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, BasicAuthUser::count());

        // 設定に無い範囲は404
        $this->actingAs($manager, 'admin')->patch('/app/admin/basic-auth/other', ['on' => '1'])->assertNotFound();
        $this->actingAs($manager, 'admin')
            ->post('/app/admin/basic-auth/other/users', ['username' => 'staff', 'password' => 'secret-pass'])
            ->assertNotFound();
        $this->assertFileDoesNotExist($this->file('other.on'));
    }

    public function test_area_added_in_config_works_like_the_others(): void
    {
        config(['neobit.security.basic_auth_areas' => ['docs' => ['label' => '資料ページ', 'path' => '/docs/']]]);
        $manager = $this->manager();

        // 設定に書いた範囲の枠が出る。訪問者画面の説明には、範囲が重なるときの案内が付く
        $this->actingAs($manager, 'admin')->get(route('admin.basic-auth.index'))
            ->assertOk()
            ->assertSeeInOrder(['id="basic-auth-site"', 'id="basic-auth-admin"', '資料ページ', 'id="basic-auth-docs"'], false)
            ->assertSee('/docs と、その下の全部のURLに掛けます。')
            ->assertSee('そこはその範囲のユーザーで開きます。');

        // ユーザーを追加して掛けると、その範囲のファイルだけができる
        $this->actingAs($manager, 'admin')
            ->post(route('admin.basic-auth.store', 'docs'), ['area' => 'docs', 'username' => 'reader', 'password' => 'reader-pass'])
            ->assertSessionHas('status', '資料ページのユーザー「reader」を追加しました。');
        $this->actingAs($manager, 'admin')->patch(route('admin.basic-auth.update', 'docs'), ['on' => '1'])
            ->assertSessionHas('status', '資料ページのベーシック認証の設定を保存しました。');
        $this->assertSame(['reader'], array_keys($this->htpasswd('docs')));
        $this->assertFileExists($this->file('docs.on'));
        $this->assertFileDoesNotExist($this->file('site.on'));
        $this->assertFileDoesNotExist($this->file('site.htpasswd'));

        // 掛けている間は最後のユーザーを削除できず、外すと削除できる
        $reader = BasicAuthUser::where('area', 'docs')->firstOrFail();
        $this->actingAs($manager, 'admin')->delete(route('admin.basic-auth.destroy', $reader))->assertSessionHas('error');
        $this->actingAs($manager, 'admin')->patch(route('admin.basic-auth.update', 'docs'), ['on' => '0']);
        $this->assertFileDoesNotExist($this->file('docs.on'));

        // 設定から消した範囲は、枠が出ず、残っているユーザーも削除できない
        config(['neobit.security.basic_auth_areas' => []]);
        $this->actingAs($manager, 'admin')->get(route('admin.basic-auth.index'))
            ->assertOk()->assertDontSee('id="basic-auth-docs"', false)->assertDontSee('reader')->assertDontSee('そこはその範囲のユーザーで開きます。');
        $this->actingAs($manager, 'admin')->delete(route('admin.basic-auth.destroy', $reader))->assertNotFound();
        $this->assertModelExists($reader);

        config(['neobit.security.basic_auth_areas' => ['docs' => ['label' => '資料ページ', 'path' => 'docs']]]);
        $this->actingAs($manager, 'admin')->delete(route('admin.basic-auth.destroy', $reader))->assertSessionHas('status');
        $this->assertModelMissing($reader);
    }

    #[DataProvider('wrongAreas')]
    public function test_wrong_areas_in_config_are_errors(array $areas, string $message): void
    {
        config(['neobit.security.basic_auth_areas' => $areas]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        BasicAuth::areas();
    }

    public static function wrongAreas(): array
    {
        $area = fn (string $path) => ['docs' => ['label' => '資料', 'path' => $path]];

        return [
            '範囲の名前が大文字' => [['Docs' => ['label' => '資料', 'path' => 'docs']], '範囲の名前は'],
            '範囲の名前が11文字' => [['abcdefghijk' => ['label' => '資料', 'path' => 'docs']], '範囲の名前は'],
            '範囲の名前が無い' => [[['label' => '資料', 'path' => 'docs']], '範囲の名前は'],
            '範囲の名前がsite' => [['site' => ['label' => '資料', 'path' => 'docs']], '範囲の名前は'],
            '範囲の名前がadmin' => [['admin' => ['label' => '資料', 'path' => 'docs']], '範囲の名前は'],
            'labelが無い' => [['docs' => ['path' => 'docs']], 'labelに'],
            'labelが空' => [['docs' => ['label' => ' ', 'path' => 'docs']], 'labelに'],
            '配列でない' => [['docs' => 'docs'], 'labelに'],
            'pathが無い' => [['docs' => ['label' => '資料']], '半角の英数字と'],
            'pathが/だけ' => [$area('/'), '半角の英数字と'],
            'pathに*' => [$area('docs/*'), '半角の英数字と'],
            'pathに"' => [$area('docs"'), '半角の英数字と'],
            'pathに改行' => [$area("docs\n"), '半角の英数字と'],
            'pathに//' => [$area('docs//a'), '半角の英数字と'],
            'pathに..' => [$area('docs/../a'), '.で始まる名前は'],
            'pathが.で始まる' => [$area('.well-known'), '.で始まる名前は'],
            'pathが管理画面' => [$area('app/admin'), '管理画面のURL'],
            'pathが管理画面の下' => [$area('app/admin/news'), '管理画面のURL'],
            'pathが管理画面の上' => [$area('app'), '管理画面のURL'],
            'pathが同じ' => [[...$area('docs'), 'docs2' => ['label' => '資料2', 'path' => '/docs']], 'ほかの範囲と同じ'],
        ];
    }

    public function test_wrong_open_paths_in_config_are_errors(): void
    {
        // メンテナンス中も通すURLのように*を書いても、下の全部にはならないので断る
        foreach (['mail/*', '', 'a b', 'a,b'] as $path) {
            config(['neobit.security.basic_auth_open_paths' => ['up', $path]]);
            try {
                BasicAuth::serverRules();
                $this->fail('断られなかったURL：'.$path);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('basic_auth_open_paths', $e->getMessage());
            }
        }
    }

    public function test_command_writes_rules_for_every_area(): void
    {
        config([
            'neobit.route.admin_path' => 'kanri',
            'neobit.security.basic_auth_open_paths' => ['up', '.well-known'],
            'neobit.security.basic_auth_areas' => [
                'inner' => ['label' => "資料の<info>奥</info>\n\\", 'path' => 'docs/v1.2'],
                'docs' => ['label' => '資料ページ', 'path' => 'docs'],
                'near' => ['label' => '管理に似たURL', 'path' => 'kanri2'],
            ],
        ]);

        $this->assertSame(0, Artisan::call('neobit:basic-auth'));
        $rules = Artisan::output();
        $storage = str_replace('\\', '/', $this->storage);

        // 目印と決まりは、訪問者画面が先頭で、ほかはURLの短い順。後ろの決まりが優先されるため
        $this->assertStringContainsString('SetEnv NEOBIT_BASIC_AUTH "site=up,.well-known,kanri docs=docs admin=kanri near=kanri2 inner=docs/v1.2"', $rules);
        preg_match_all('/AuthName "(.+)"/', $rules, $names);
        $this->assertSame(['Restricted', 'Restricted-docs', 'RestrictedAdmin', 'Restricted-near', 'Restricted-inner'], $names[1]);

        // 訪問者画面は、認証なしで開けるURLと管理画面を外す。.は符号として扱わせない
        $this->assertStringContainsString("<If \"-f '{$storage}/app/basic_auth/site.on' && -z %{ENV:REDIRECT_STATUS} && %{REQUEST_URI} !~ m#^/(up|\\.well-known|kanri)(/|$)#\">", $rules);
        $this->assertStringContainsString("<If \"-f '{$storage}/app/basic_auth/inner.on' && %{REQUEST_URI} =~ m#^/docs/v1\\.2(/|$)#\">", $rules);
        $this->assertStringContainsString("AuthUserFile \"{$storage}/app/basic_auth/inner.htpasswd\"", $rules);

        // 名前は1行のコメントにし、行末の\で次の行をコメントに巻き込まない。<…>はそのまま出る
        $this->assertStringContainsString("    # 資料の<info>奥</info>\n    <If", str_replace("\r\n", "\n", $rules));

        // 実行した人の持ち物のディレクトリを作らない
        $this->assertDirectoryDoesNotExist($this->storage.'/app/basic_auth');
    }

    public function test_screen_tells_which_areas_have_no_server_rules(): void
    {
        config(['neobit.security.basic_auth_areas' => ['docs' => ['label' => '資料ページ', 'path' => 'docs']]]);
        $manager = $this->manager();
        $notice = 'サーバーで php artisan neobit:basic-auth を実行し、出力をApache設定に組み込んでください。';

        // 決まりの目印の値 => 知らせの出る枠の数
        preg_match('/SetEnv NEOBIT_BASIC_AUTH "(.+)"/', BasicAuth::serverRules(), $match);
        $cases = [
            '' => 3,
            $match[1] => 0,
            // 足した範囲を組み込み忘れた
            str_replace(' docs=docs', '', $match[1]) => 1,
            // URLを変えて組み込み直していない
            str_replace('docs=docs', 'docs=old', $match[1]) => 1,
        ];
        foreach ($cases as $installed => $count) {
            $response = $this->actingAs($manager, 'admin')
                ->withServerVariables(['NEOBIT_BASIC_AUTH' => $installed])
                ->get(route('admin.basic-auth.index'))
                ->assertOk();
            $this->assertSame($count, substr_count($response->getContent(), $notice), "目印：{$installed}");
        }

        // 認証なしで開けるURLを変えたときは、訪問者画面だけ
        config(['neobit.security.basic_auth_open_paths' => ['up']]);
        $this->assertFalse(BasicAuth::isInstalled('site', ['NEOBIT_BASIC_AUTH' => $match[1]]));
        $this->assertTrue(BasicAuth::isInstalled('admin', ['NEOBIT_BASIC_AUTH' => $match[1]]));
    }

    public function test_screen_lists_open_paths_from_config(): void
    {
        $manager = $this->manager();

        // 設定に書いたURLを並べる。管理画面のURLは、自分の枠があるので並べない
        config(['neobit.security.basic_auth_open_paths' => ['up', '/mail/unsubscribe/', '.well-known', 'app/admin']]);
        $this->actingAs($manager, 'admin')->get(route('admin.basic-auth.index'))
            ->assertOk()
            ->assertSee('>/up・/mail/unsubscribe・/.well-known と、その下には掛けません。', false);

        // 1つも書いていなければ、文を出さない
        config(['neobit.security.basic_auth_open_paths' => []]);
        $this->actingAs($manager, 'admin')->get(route('admin.basic-auth.index'))
            ->assertOk()
            ->assertDontSee('その下には掛けません。');
    }

    public function test_staff_who_is_not_a_manager_is_sent_away(): void
    {
        $staff = $this->manager(StaffAcl::Staff);

        $this->actingAs($staff, 'admin')->get(route('admin.basic-auth.index'))->assertRedirect(route('admin.staff.edit', $staff));
    }

    public function test_add_user_rejects_names_that_break_htpasswd(): void
    {
        // 画面の外から呼ばれても、前後の空白は外して登録する
        BasicAuth::addUser('site', "  staff\n", 'secret-password');
        $this->assertSame(['staff'], array_keys($this->htpasswd('site')));

        // 真ん中の改行や:は、.htpasswdに行を書き足せてしまうので断る
        foreach (["evil\nroot", 'evil:hash'] as $username) {
            try {
                BasicAuth::addUser('site', $username, 'secret-password');
                $this->fail('断られなかったユーザー名：'.$username);
            } catch (InvalidArgumentException) {
            }
        }
        $this->assertSame(['staff'], array_keys($this->htpasswd('site')));
        $this->assertSame(1, BasicAuthUser::query()->count());
    }
}
