<?php

namespace Tests\Feature;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Tests\TestCase;

/**
 * 死活監視（GET /up。Neobit\Core\Http\Controllers\HealthCheckController）。
 * Laravelの/upと同じ働きで、Bladeの画面を使わない。
 */
class HealthCheckTest extends TestCase
{
    public function test_returns_up_as_plain_text(): void
    {
        $response = $this->get('/up');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertSame("up\n", $response->getContent());
    }

    public function test_returns_json_when_asked(): void
    {
        $this->getJson('/up')
            ->assertOk()
            ->assertExactJson(['status' => 'up']);
    }

    public function test_does_not_render_any_view(): void
    {
        // 最初のアクセスでは、入口の見張りが自分の404とメンテナンス中の画面を書き出すので、先に済ませておく
        $this->get('/up')->assertOk();

        // どの画面を描いても名前を残す。Laravelの/upはView::file()で画面を描くので、ここに残る
        $rendered = [];
        View::composer('*', function ($view) use (&$rendered) {
            $rendered[] = $view->name();
        });

        $this->get('/up')->assertOk();

        $this->assertSame([], $rendered);
    }

    public function test_does_not_start_a_session(): void
    {
        $this->get('/up')
            ->assertOk()
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookieMissing('XSRF-TOKEN');
    }

    public function test_returns_down_when_a_diagnosis_fails(): void
    {
        // デバッグのときは例外をそのまま出すので、本番と同じ形にして試す
        config(['app.debug' => false]);
        Event::listen(DiagnosingHealth::class, function () {
            throw new RuntimeException('DBに繋がらない');
        });

        $response = $this->get('/up');

        $response->assertStatus(500);
        $this->assertSame("down\n", $response->getContent());
        $this->getJson('/up')->assertStatus(500)->assertExactJson(['status' => 'down']);
    }

    public function test_stays_open_during_artisan_down(): void
    {
        // php artisan downの目印は、storage/framework/downに置かれる
        File::ensureDirectoryExists(storage_path('framework'));
        $this->app->maintenanceMode()->activate([]);

        try {
            $this->get('/up')->assertOk();
            $this->get('/')->assertStatus(503);
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }
}
