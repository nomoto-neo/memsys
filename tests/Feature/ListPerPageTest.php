<?php

namespace Tests\Feature;

use App\Enums\StaffAcl;
use App\Models\Category;
use App\Models\Member;
use App\Models\News;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * 一覧の1ページの件数（SearchableListのPER_PAGE_OPTIONS）。件数を選べる一覧（管理画面の会員）では、
 * 選んだ件数を検索条件とは別に保存し、選択肢に無い値は捨てて既定に戻す。件数が固定の一覧（管理画面の
 * ニュース）では、perpageを送っても件数は変わらない。
 */
class ListPerPageTest extends TestCase
{
    use RefreshDatabase;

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

    /** 会員を120人作り、管理者でログインする */
    private function membersAsManager(): void
    {
        // メールアドレスは重ならないよう連番にする。ファクトリーは1件ごとにFakerを作るので、unique()が効かない
        Member::factory()->count(120)
            ->sequence(fn ($sequence) => ['email' => "member{$sequence->index}@example.com"])
            ->create();
        $this->actingAs($this->manager(), 'admin');
    }

    /** 会員の一覧を開き、1ページの件数を返す */
    private function memberListPerPage(string $url = '/app/admin/members'): int
    {
        $response = $this->get($url)->assertOk();

        return $response->viewData('records')->perPage();
    }

    public function test_default_is_first_option_and_select_is_shown(): void
    {
        $this->membersAsManager();

        $response = $this->get('/app/admin/members')->assertOk();

        $this->assertSame(20, $response->viewData('records')->perPage());
        $this->assertCount(20, $response->viewData('records')->items());
        $response->assertSee('name="perpage"', false);
        $response->assertSee('<option value="20" selected>20件ずつ</option>', false);
    }

    public function test_choosing_count_applies_it_from_first_page(): void
    {
        $this->membersAsManager();

        $this->post('/app/admin/members', ['perpage' => '50'])
            ->assertRedirect('/app/admin/members?page=1');

        $response = $this->get('/app/admin/members?page=1')->assertOk();
        $this->assertSame(50, $response->viewData('records')->perPage());
        $this->assertCount(50, $response->viewData('records')->items());
        $response->assertSee('<option value="50" selected>50件ずつ</option>', false);

        // 3ページ目は残りの20人
        $this->assertCount(20, $this->get('/app/admin/members?page=3')->viewData('records')->items());
    }

    public function test_count_survives_reopening_from_menu(): void
    {
        $this->membersAsManager();

        $this->post('/app/admin/members', ['perpage' => '100', 'email' => 'example']);

        // メニューから入る（?pageが無い）と、検索条件は消えるが件数は残る
        $response = $this->get('/app/admin/members')->assertOk();
        $this->assertNull($response->viewData('filters')['email']);
        $this->assertSame(100, $response->viewData('records')->perPage());
    }

    public function test_values_not_in_options_fall_back_to_default(): void
    {
        $this->membersAsManager();

        foreach (['100000', 'abc', '0', '-20', '50.0', ['50']] as $value) {
            // いったん50件にしてから、選択肢に無い値を送る
            $this->post('/app/admin/members', ['perpage' => '50']);
            $this->post('/app/admin/members', ['perpage' => $value]);

            $this->assertSame(20, $this->memberListPerPage('/app/admin/members?page=1'), json_encode($value));
        }
    }

    public function test_stored_count_not_in_options_is_ignored(): void
    {
        $this->membersAsManager();

        // 前の選択肢で保存した件数が、セッションに残っているとき
        $this->withSession(['perpage_session.admin.members.index' => 30]);

        $this->assertSame(20, $this->memberListPerPage());
    }

    public function test_fixed_list_ignores_perpage_and_has_no_select(): void
    {
        $this->actingAs($this->manager(), 'admin');
        $category = Category::create(['name' => 'お知らせ', 'seq' => 0]);
        foreach (range(1, 30) as $i) {
            News::create([
                'title' => "記事{$i}",
                'article_date' => '2026-10-01',
                'disp_flg' => true,
                'members_only' => false,
                'body' => '<p>本文</p>',
                'list_image' => 'list.jpg',
            ])->categories()->attach($category->id);
        }

        $this->post('/app/admin/news', ['perpage' => '50']);

        $response = $this->get('/app/admin/news?page=1')->assertOk();
        $this->assertSame(20, $response->viewData('records')->perPage());
        $response->assertDontSee('name="perpage"', false);
    }

    public function test_chosen_count_does_not_limit_csv_download(): void
    {
        $this->membersAsManager();

        $this->post('/app/admin/members', ['perpage' => '50']);

        $response = $this->get('/app/admin/members/csv')->assertOk();
        $rows = array_filter(preg_split('/\r\n|\n/', $response->streamedContent()), fn ($line) => $line !== '');

        // 見出しの1行と、会員の全員
        $this->assertCount(121, $rows);
    }
}
