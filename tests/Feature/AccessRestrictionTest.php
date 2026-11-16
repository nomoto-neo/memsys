<?php

namespace Tests\Feature;

use App\Enums\StaffAcl;
use App\Models\Staff;
use App\Services\MailUnsubscribe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Models\OperationLog;
use Neobit\Core\Security\AccessRestriction;
use Tests\TestCase;
use Neobit\Core\Models\Setting;

/**
 * アクセス制限（Neobit\Core\Security\AccessRestriction）。サイト（訪問者画面）と管理画面のそれぞれに、
 * 管理画面の「アクセス制限」でチェックを入れたときだけ掛かる。2つは独立していて、管理画面のIPアドレスはサイトの制限では通さない。
 * サイトの制限（RestrictSiteAccess）はメンテナンス中の画面を、管理画面の制限（RestrictAdminAccess）は404を返す。
 */
class AccessRestrictionTest extends TestCase
{
    use RefreshDatabase;

    /** サイトのIPアドレス・管理画面のIPアドレス・そのほかのIPアドレス */
    private const OFFICE_IP = '203.0.113.10';

    private const ADMIN_IP = '192.0.2.50';

    private const OTHER_IP = '198.51.100.20';

    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function manager(): Staff
    {
        return Staff::create([
            'name' => '管理 花子',
            'login_id' => 'hanako',
            'email' => 'hanako@example.com',
            'password' => Hash::make('staff-password'),
            'acl' => StaffAcl::Manager,
        ]);
    }

    // ---- サイト（訪問者画面） ----

    public function test_nothing_is_restricted_unless_checked(): void
    {
        // .envにIPアドレスがあっても、画面でチェックを入れなければ、どちらも制限しない
        config(['neobit.security.site_allowed_ips' => [self::OFFICE_IP], 'neobit.security.admin_allowed_ips' => [self::ADMIN_IP]]);

        $this->fromIp(self::OTHER_IP)->get('/')->assertOk()->assertDontSee('メンテナンス中');
        $this->fromIp(self::OTHER_IP)->get('/app/admin/login')->assertOk();
    }

    public function test_site_shows_the_maintenance_page_to_other_addresses(): void
    {
        AccessRestriction::save(true, self::OFFICE_IP, false, '');

        // ルートが無いURLでも、同じ画面を出す。ヘッダーも付く
        foreach (['/', '/login', '/no-such-page'] as $path) {
            $this->fromIp(self::OTHER_IP)->get($path)
                ->assertStatus(503)
                ->assertSee('ただいまメンテナンス中です')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        }

        $this->fromIp(self::OFFICE_IP)->get('/')->assertOk()->assertDontSee('メンテナンス中');
    }

    public function test_site_restriction_does_not_touch_the_admin(): void
    {
        AccessRestriction::save(true, self::OFFICE_IP, false, '');

        // サイトのIPアドレスに無くても、管理画面は開ける
        $this->fromIp(self::OTHER_IP)->get('/app/admin/login')->assertOk();
    }

    public function test_site_lets_in_env_addresses_and_ranges(): void
    {
        config(['neobit.security.site_allowed_ips' => ['203.0.113.0/24']]);
        AccessRestriction::save(true, '', true, self::ADMIN_IP);

        $this->fromIp(self::OFFICE_IP)->get('/')->assertOk();
        $this->fromIp(self::OTHER_IP)->get('/')->assertStatus(503);
        $this->fromIp(self::ADMIN_IP)->get('/app/admin/login')->assertOk();
    }

    public function test_admin_addresses_do_not_open_the_restricted_site(): void
    {
        // サイトと管理画面は独立。管理画面の一覧（画面と.env）にあっても、サイトの一覧に無ければメンテナンス中の画面
        config(['neobit.security.admin_allowed_ips' => ['192.0.2.60']]);
        AccessRestriction::save(true, self::OFFICE_IP, true, self::ADMIN_IP);

        $this->fromIp(self::ADMIN_IP)->get('/')->assertStatus(503);
        $this->fromIp('192.0.2.60')->get('/')->assertStatus(503);
        $this->fromIp(self::ADMIN_IP)->get('/app/admin/login')->assertOk();
    }

    public function test_health_check_and_unsubscribe_stay_open(): void
    {
        AccessRestriction::save(true, self::OFFICE_IP, false, '');

        $this->fromIp(self::OTHER_IP)->get('/up')->assertOk();
        $this->fromIp(self::OTHER_IP)->get(MailUnsubscribe::url('member@example.com'))->assertOk()->assertSee('配信を停止する');
        $this->fromIp(self::OTHER_IP)->post(MailUnsubscribe::url('member@example.com'))->assertOk();
    }

    public function test_uploaded_files_and_configured_paths_stay_open(): void
    {
        AccessRestriction::save(true, self::OFFICE_IP, false, '');

        // アップロードしたファイルのルートまで届く。見せてよいかはルートが確かめるので、セッションに無い一時ファイルは404
        $this->fromIp(self::OTHER_IP)->get('/uploads/tmp/abcdefghijkl.png')->assertNotFound();

        // 設定のmaintenance_open_pathsに書いたURLは通す
        $this->fromIp(self::OTHER_IP)->get('/news')->assertStatus(503);
        config(['neobit.security.maintenance_open_paths' => ['up', 'news']]);
        $this->fromIp(self::OTHER_IP)->get('/news')->assertOk();
    }

    // ---- 管理画面 ----

    public function test_admin_is_hidden_from_other_addresses(): void
    {
        config(['neobit.security.admin_allowed_ips' => [self::OFFICE_IP]]);
        AccessRestriction::save(false, '', true, '');

        // ログイン画面も、ログインの要る画面も、404にする。ログイン画面へは回さない
        $this->fromIp(self::OTHER_IP)->get('/app/admin/login')->assertNotFound();
        $this->fromIp(self::OTHER_IP)->get('/app/admin')->assertNotFound();
        $this->fromIp(self::OTHER_IP)->post('/app/admin/login', ['login_id' => 'x', 'password' => 'y'])->assertNotFound();

        // サイトは、どこからでも開ける
        $this->fromIp(self::OTHER_IP)->get('/')->assertOk();
        $this->fromIp(self::OTHER_IP)->get('/login')->assertOk();

        // .envのIPアドレスは、画面の一覧に書かなくても開ける
        $this->fromIp(self::OFFICE_IP)->get('/app/admin/login')->assertOk();
        $this->fromIp(self::OFFICE_IP)->get('/app/admin')->assertRedirect(route('admin.login'));
    }

    // ---- 画面 ----

    public function test_manager_saves_the_settings_from_the_screen(): void
    {
        // 設定ファイルで管理画面を開けるIPアドレスから操作する
        config(['neobit.security.admin_allowed_ips' => ['192.0.2.99']]);
        $manager = $this->manager();

        // 設定ファイルで常に許可しているIPアドレスを、欄の上に出す
        $this->fromIp('192.0.2.99')->actingAs($manager, 'admin')
            ->get(route('admin.access-restriction.index'))
            ->assertOk()
            ->assertSee('次のIPアドレスは、設定ファイルにより常に許可されています。')
            ->assertSee('192.0.2.99');

        // 1行に1つ。# から後ろはコメントで、空白は挟んでも挟まなくてもよい。行の頭が # の行は使わない
        $siteText = self::OFFICE_IP."  # 事務所\n198.51.100.0/24#支社, 本社\n# 203.0.113.11  # 自宅（一時的に外す）";
        $this->fromIp('192.0.2.99')->actingAs($manager, 'admin')
            ->patch(route('admin.access-restriction.update'), [
                'site_restricted' => '1',
                'site_ips' => str_replace("\n", "\r\n", $siteText),
                'admin_restricted' => '1',
                'admin_ips' => self::ADMIN_IP,
            ])
            ->assertRedirect(route('admin.access-restriction.index'));

        $settings = AccessRestriction::settings();
        $this->assertTrue($settings['site_restricted']);
        $this->assertSame([self::OFFICE_IP, '198.51.100.0/24'], $settings['site_ips']);
        $this->assertTrue($settings['admin_restricted']);
        $this->assertSame([self::ADMIN_IP], $settings['admin_ips']);

        // 入力した文は、コメントも並び順もそのまま画面に出す
        $this->assertSame($siteText, $settings['site_text']);
        $this->fromIp('192.0.2.99')->actingAs($manager, 'admin')
            ->get(route('admin.access-restriction.index'))
            ->assertSee('# 203.0.113.11  # 自宅（一時的に外す）');

        // 操作ログには、使うIPアドレスとコメントを並べる
        $log = OperationLog::where('action', OperationLogAction::AccessRestrictionChange->value)->sole();
        $this->assertStringContainsString(self::OFFICE_IP.'（事務所） 198.51.100.0/24（支社, 本社）', json_encode($log->detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->assertStringContainsString('管理画面を開けるIPアドレス：'.self::ADMIN_IP, json_encode($log->detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString('203.0.113.11', json_encode($log->detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function test_commas_are_no_longer_separators(): void
    {
        // カンマで区切った2つは、1つの正しくない形として知らせる
        $this->fromIp('192.0.2.99')->actingAs($this->manager(), 'admin')
            ->patch(route('admin.access-restriction.update'), ['site_restricted' => '0', 'site_ips' => self::OFFICE_IP.', 203.0.113.11', 'admin_restricted' => '0', 'admin_ips' => ''])
            ->assertSessionHasErrors('site_ips');
    }

    public function test_lists_saved_before_comments_are_shown_one_per_line(): void
    {
        // コメントを書けるようになる前に保存した設定は、入力した文が無いので、一覧を1行1つにして出す
        Setting::put('access.site_allowed_ips', [self::OFFICE_IP, '198.51.100.0/24']);

        $this->assertSame(self::OFFICE_IP."\n198.51.100.0/24", AccessRestriction::settings()['site_text']);
    }

    public function test_settings_that_lock_out_the_current_address_are_not_saved(): void
    {
        $manager = $this->manager();

        // 管理画面の制限を掛けるのに、自分が管理画面のIPアドレスに無い
        $this->fromIp(self::OTHER_IP)->actingAs($manager, 'admin')
            ->patch(route('admin.access-restriction.update'), ['site_restricted' => '0', 'site_ips' => '', 'admin_restricted' => '1', 'admin_ips' => self::ADMIN_IP])
            ->assertSessionHasErrors(['admin_ips' => 'あなたのIPアドレス（'.self::OTHER_IP.'）が「管理画面を開けるIPアドレス」に無いので、保存すると管理画面を開けなくなります。']);

        // IPアドレスの形になっていないもの
        $this->fromIp(self::OTHER_IP)->actingAs($manager, 'admin')
            ->patch(route('admin.access-restriction.update'), ['site_restricted' => '0', 'site_ips' => 'example.com', 'admin_restricted' => '0', 'admin_ips' => ''])
            ->assertSessionHasErrors('site_ips');

        $this->assertFalse(AccessRestriction::settings()['admin_restricted']);

        // サイトの制限は管理画面に影響しないので、自分がサイトのIPアドレスに無くても保存できる
        $this->fromIp(self::OTHER_IP)->actingAs($manager, 'admin')
            ->patch(route('admin.access-restriction.update'), ['site_restricted' => '1', 'site_ips' => self::OFFICE_IP, 'admin_restricted' => '0', 'admin_ips' => ''])
            ->assertSessionHasNoErrors();
        $this->assertTrue(AccessRestriction::settings()['site_restricted']);
    }

    // ---- 非常口のコマンド ----

    public function test_command_turns_both_restrictions_off(): void
    {
        AccessRestriction::save(true, self::OFFICE_IP, true, self::ADMIN_IP.' # 制作会社');

        $this->artisan('neobit:access-denied-off')->assertSuccessful();

        // 両方の制限を外し、IPアドレスの一覧とコメントは、次に制限を掛けるときのために残す
        $settings = AccessRestriction::settings();
        $this->assertFalse($settings['site_restricted']);
        $this->assertFalse($settings['admin_restricted']);
        $this->assertSame([self::OFFICE_IP], $settings['site_ips']);
        $this->assertSame([self::ADMIN_IP], $settings['admin_ips']);
        $this->assertSame(self::ADMIN_IP.' # 制作会社', $settings['admin_text']);

        $this->fromIp(self::OTHER_IP)->get('/')->assertOk();
        $this->fromIp(self::OTHER_IP)->get('/app/admin/login')->assertOk();
    }
}
