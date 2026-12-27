<?php

namespace Tests\Feature;

use App\Enums\StaffAcl;
use App\Models\Member;
use App\Models\Staff;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Neobit\Core\Enums\OperationLogAction;
use Neobit\Core\Http\FrameworkMiddleware;
use Neobit\Core\Http\Middleware\AjaxFormResponse;
use Neobit\Core\Http\Middleware\ApplyRedirects;
use Neobit\Core\Http\Middleware\NoIndexHeader;
use Neobit\Core\Http\Middleware\NormalizeInput;
use Neobit\Core\Http\Middleware\RejectBlockedIp;
use Neobit\Core\Http\Middleware\RestrictAdminAccess;
use Neobit\Core\Http\Middleware\RestrictSiteAccess;
use Neobit\Core\Http\Middleware\RunScheduleOnRequest;
use Neobit\Core\Http\Middleware\SecurityHeaders;
use Neobit\Core\Models\OperationLog;
use Neobit\Core\NeobitServiceProvider;
use Neobit\Core\Routing\FrameworkRoutes;
use Tests\TestCase;

/**
 * フレームワークが案件の代わりに行う組み込み（FrameworkMiddleware・FrameworkRoutes::admin()・NeobitServiceProvider）。
 * 案件は1行ずつ呼ぶだけなので、守りの種類と順番が変わっていないことを、ここで確かめる。
 */
class FrameworkMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_middleware_runs_in_the_fixed_order(): void
    {
        $kernel = $this->app->make(Kernel::class);

        // 開発用のパッケージが後ろに足すものがあるので、フレームワークのものだけを取り出して比べる
        $framework = array_filter($kernel->getGlobalMiddleware(), fn (string $class) => str_starts_with($class, 'Neobit\\'));
        $this->assertSame([
            RejectBlockedIp::class,
            RunScheduleOnRequest::class,
            SecurityHeaders::class,
            RestrictSiteAccess::class,
            ApplyRedirects::class,
        ], array_values($framework));
        $this->assertSame(
            [AjaxFormResponse::class, NormalizeInput::class],
            array_slice($kernel->getMiddlewareGroups()['web'], -2),
        );
    }

    public function test_admin_address_is_checked_right_before_the_login(): void
    {
        // 後だと、入ってよいIPアドレスのほかから開いたときに、404ではなくログイン画面へ移ってしまう
        $priority = $this->app->make(Kernel::class)->getMiddlewarePriority();

        $this->assertSame(
            array_search(AuthenticatesRequests::class, $priority, true) - 1,
            array_search(RestrictAdminAccess::class, $priority, true),
        );
    }

    public function test_aliases_of_the_project_are_kept(): void
    {
        // Laravelのalias()は前の登録を捨てるので、フレームワークが呼ぶと、案件の短い名前が消える
        $middleware = new Middleware();
        $middleware->alias(['project.only' => NoIndexHeader::class]);
        FrameworkMiddleware::register($middleware);
        FrameworkMiddleware::loginRedirects($middleware, [], default: ['login', 'mypage']);

        $this->assertSame(NoIndexHeader::class, $middleware->getMiddlewareAliases()['project.only']);
    }

    public function test_guests_are_sent_to_the_login_of_each_kind(): void
    {
        // 名前の無いルートも、どの頭にも当たらないときの組を使う。固定ページのルートに当たらないURLにする
        Route::middleware(['web', 'auth:web'])->get('/_test/no-name', fn () => 'ok');

        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('company.mypage'))->assertRedirect(route('company.login'));
        $this->get(route('mypage'))->assertRedirect(route('login'));
        $this->get('/_test/no-name')->assertRedirect(route('login'));
    }

    public function test_logged_in_users_are_sent_away_from_the_login(): void
    {
        $staff = Staff::create([
            'name' => '管理 花子',
            'login_id' => 'hanako',
            'email' => 'hanako@example.com',
            'password' => Hash::make('correct-password'),
            'acl' => StaffAcl::Manager,
        ]);

        $this->actingAs($staff, 'admin')
            ->get(route('admin.login'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs(Member::factory()->create(), 'web')
            ->get(route('login'))->assertRedirect(route('mypage'));
    }

    public function test_admin_routes_get_the_prefix_and_the_protection(): void
    {
        // 設定で変えた頭のURLと、IPアドレスの制限・検索に出さないヘッダーが、まとめて付くこと
        config(['neobit.route.admin_path' => 'control/panel']);
        $file = storage_path('admin_routes.php');
        File::put($file, '<?php Illuminate\Support\Facades\Route::get("/sample", fn () => "ok")->name("sample");');
        FrameworkRoutes::admin($file);
        Route::getRoutes()->refreshNameLookups();

        $route = Route::getRoutes()->getByName('admin.sample');
        $this->assertSame('control/panel/sample', $route->uri());
        $this->assertSame(['web', RestrictAdminAccess::class, NoIndexHeader::class], $route->gatherMiddleware());
    }

    public function test_passkey_package_does_not_open_its_own_urls(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri());

        $this->assertSame([], $uris->filter(fn (string $uri) => str_starts_with($uri, 'passkeys/') || str_starts_with($uri, 'user/passkeys'))->values()->all());
        $this->get('/passkeys/login/options')->assertNotFound();
    }

    public function test_login_and_logout_are_recorded_once(): void
    {
        $member = Member::factory()->create();

        Auth::guard('web')->login($member);
        Auth::guard('web')->logout();

        $actions = OperationLog::where('operator_type', 'member')->where('operator_id', $member->id)->orderBy('id')->pluck('action')->all();
        $this->assertEquals([OperationLogAction::Login, OperationLogAction::Logout], $actions);
    }

    public function test_forwarded_address_is_used_only_from_a_trusted_proxy(): void
    {
        // 設定は起動のときに読むので、値を入れてから、サービスプロバイダーの起動をやり直す
        config(['neobit.security.trusted_proxies' => ['10.0.0.5']]);
        (new NeobitServiceProvider($this->app))->boot();
        Route::get('/_test/client-address', fn (Request $request) => $request->ip());

        $forwarded = ['X-Forwarded-For' => '203.0.113.7'];
        $this->assertSame('203.0.113.7', $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('/_test/client-address', $forwarded)->getContent());
        $this->assertSame('198.51.100.9', $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->get('/_test/client-address', $forwarded)->getContent());
    }
}
