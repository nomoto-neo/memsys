<?php

namespace Tests\Feature;

use App\Enums\StaffAcl;
use App\Models\Category;
use App\Models\Member;
use App\Models\News;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\ReadsSentMail;
use Tests\TestCase;

/**
 * 同時の編集の後勝ちを防ぐ仕組み（FormFlowの__form_hash）。編集の画面を開いた後に、ほかの画面で
 * フォームの値が変わっていたら、確認画面へ進むときと保存のときに断り、入力を残して編集の画面へ戻す。
 */
class FormHashTest extends TestCase
{
    use ReadsSentMail;
    use RefreshDatabase;

    private const CHANGED_MESSAGE = 'このデータはほかの画面で更新されたようです。';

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

    private function news(): News
    {
        $news = News::create([
            'title' => '秋のイベント',
            'article_date' => '2026-10-01',
            'disp_flg' => true,
            'members_only' => false,
            'body' => '<p>本文</p>',
            'list_image' => 'list.jpg',
        ]);
        $news->categories()->attach(Category::create(['name' => 'お知らせ', 'seq' => 0])->id);

        return $news;
    }

    /** ニュースの編集の画面を開き、タイトルを$titleに替えた入力を返す */
    private function editNews(Staff $manager, News $news, string $title): array
    {
        $this->actingAs($manager, 'admin');

        return [
            '__form_hash' => $this->formHash(route('admin.news.edit', $news)),
            'title' => $title,
            'article_date' => '2026-10-01',
            'disp_flg' => '1',
            'members_only' => '0',
            'category_ids' => $news->categories()->pluck('t_categories.id')->all(),
            'body' => '<p>本文</p>',
            'list_image' => 'list.jpg',
        ];
    }

    public function test_confirm_and_update_pass_when_nothing_changed(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');

        // 確認画面の「戻る」と「更新する」のフォームに、開いたときのハッシュが持ち回られる
        $this->patch(route('admin.news.confirm.update', $news), $input)
            ->assertOk()
            ->assertSee('name="__form_hash" value="'.$input['__form_hash'].'"', false);

        $this->patch(route('admin.news.update', $news), $input)->assertRedirect();

        $this->assertSame('冬のイベント', $news->fresh()->title);
    }

    public function test_confirm_is_refused_after_another_save(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');

        // 編集の画面を開いた後に、ほかの画面でタイトルが変わった
        $news->update(['title' => 'ほかの人の直し']);
        $current = $this->formHash(route('admin.news.edit', $news));

        // 入力を残し、ハッシュだけを今のものに替えて、編集の画面へ戻す
        $this->patch(route('admin.news.confirm.update', $news), $input)
            ->assertRedirect(route('admin.news.edit', $news))
            ->assertSessionHas('error', self::CHANGED_MESSAGE)
            ->assertSessionHasInput('title', '冬のイベント')
            ->assertSessionHasInput('__form_hash', $current);

        $this->assertSame('ほかの人の直し', $news->fresh()->title);
    }

    public function test_update_is_refused_after_another_save_and_resubmitting_overwrites(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');
        $this->patch(route('admin.news.confirm.update', $news), $input)->assertOk();

        // 確認画面を開いている間に、ほかの画面でタイトルが変わった
        $news->update(['title' => 'ほかの人の直し']);

        $this->patch(route('admin.news.update', $news), $input)
            ->assertRedirect(route('admin.news.edit', $news))
            ->assertSessionHas('error', self::CHANGED_MESSAGE);

        $this->assertSame('ほかの人の直し', $news->fresh()->title);

        // 戻った編集の画面は、入力した値と今のハッシュを持つので、もう一度進めば上書きできる
        $this->get(route('admin.news.edit', $news))
            ->assertSee('value="冬のイベント"', false)
            ->assertSee(self::CHANGED_MESSAGE);
        $input['__form_hash'] = $this->formHash(route('admin.news.edit', $news));

        $this->patch(route('admin.news.update', $news), $input)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('冬のイベント', $news->fresh()->title);
    }

    /** ブラウザは、前の画面として確認画面のURLを送る。確認画面は送信でしか開けないので、そこへ戻すと404になる */
    public function test_update_refused_on_the_confirm_screen_returns_to_the_edit_screen(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $other = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');
        $otherInput = $this->editNews($manager, $other, '春のイベント');

        // 2件の確認画面を、続けて開いておく
        foreach ([[$news, $input], [$other, $otherInput]] as [$record, $values]) {
            $this->from(route('admin.news.edit', $record))
                ->patch(route('admin.news.confirm.update', $record), $values)
                ->assertOk();
        }

        // 確認画面を読み直しても、元の入力画面を忘れない
        $this->from(route('admin.news.confirm.update', $news))
            ->patch(route('admin.news.confirm.update', $news), $input)
            ->assertOk();

        News::query()->update(['title' => 'ほかの人の直し']);

        // それぞれの編集の画面へ戻り、入力と知らせが残る
        foreach ([[$news, $input], [$other, $otherInput]] as [$record, $values]) {
            $this->from(route('admin.news.confirm.update', $record))
                ->patch(route('admin.news.update', $record), $values)
                ->assertRedirect(route('admin.news.edit', $record))
                ->assertSessionHas('error', self::CHANGED_MESSAGE)
                ->assertSessionHasInput('title', $values['title']);
        }

        // 検証のエラーも、同じところへ戻る
        $this->from(route('admin.news.confirm.update', $news))
            ->patch(route('admin.news.update', $news), ['title' => ''] + $input)
            ->assertRedirect(route('admin.news.edit', $news))
            ->assertSessionHasErrors('title');
    }

    /** httpsをほどくプロキシの後ろでは、ブラウザの送るURLと、Laravelの作るURLのスキームが違うことがある */
    public function test_return_page_is_found_when_the_scheme_differs(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');
        $https = fn (string $url): string => str_replace('http://', 'https://', $url);

        $this->withHeader('referer', $https(route('admin.news.edit', $news)))
            ->patch(route('admin.news.confirm.update', $news), $input)
            ->assertOk();

        $this->withHeader('referer', $https(route('admin.news.confirm.update', $news)))
            ->patch(route('admin.news.update', $news), ['title' => ''] + $input)
            ->assertRedirect($https(route('admin.news.edit', $news)))
            ->assertSessionHasErrors('title');
    }

    public function test_store_refused_on_the_confirm_screen_returns_to_the_create_screen(): void
    {
        $this->actingAs($this->manager(), 'admin');
        $input = ['title' => '会社概要', 'slug' => 'about', 'body' => '<p>本文</p>', 'disp_flg' => '1'];

        $this->from(route('admin.pages.create'))
            ->post(route('admin.pages.confirm.store'), $input)
            ->assertOk();

        $this->from(route('admin.pages.confirm.store'))
            ->post(route('admin.pages.store'), ['title' => ''] + $input)
            ->assertRedirect(route('admin.pages.create'))
            ->assertSessionHasErrors('title');
    }

    public function test_other_site_is_not_remembered_as_the_input_screen(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');

        $this->withHeader('referer', 'https://evil.example/page')
            ->patch(route('admin.news.confirm.update', $news), $input)
            ->assertOk()
            ->assertSessionMissing('form_input_pages');
    }

    public function test_missing_or_wrong_hash_is_refused(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');

        // 編集のフォームにhiddenを書き忘れたときも、断る
        foreach ([null, 'wrong', ['array']] as $hash) {
            $this->patch(route('admin.news.update', $news), ['__form_hash' => $hash] + $input)
                ->assertRedirect(route('admin.news.edit', $news))
                ->assertSessionHas('error', self::CHANGED_MESSAGE);
        }

        $this->assertSame('秋のイベント', $news->fresh()->title);
    }

    public function test_change_outside_the_form_is_not_refused(): void
    {
        $manager = $this->manager();
        $news = $this->news();
        $input = $this->editNews($manager, $news, '冬のイベント');

        // フォームに無い列だけが変わったときは、保存しても消えないので断らない
        News::whereKey($news->id)->update(['updated_at' => now()->addHour()]);

        $this->patch(route('admin.news.update', $news), $input)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('冬のイベント', $news->fresh()->title);
    }

    public function test_mypage_without_confirm_screen_is_refused(): void
    {
        $member = Member::factory()->create(['email' => 'old@example.com', 'phone' => '03-1111-2222']);
        $this->actingAs($member, 'web');
        $hash = $this->formHash('/mypage/edit');

        // マイページを開いた後に、スタッフが電話番号を直した
        Member::whereKey($member->id)->update(['phone' => '03-9999-9999']);

        $this->patch('/mypage/update', $this->profileOf($member, ['__form_hash' => $hash, 'name' => '新しい名前']))
            ->assertRedirect('/mypage/edit')
            ->assertSessionHas('error', self::CHANGED_MESSAGE)
            ->assertSessionHasInput('name', '新しい名前');

        $this->assertSame([$member->name, '03-9999-9999'], [$member->fresh()->name, $member->fresh()->phone]);
    }

    public function test_email_change_is_refused_when_changed_while_waiting_for_the_code(): void
    {
        $member = Member::factory()->create(['email' => 'old@example.com', 'phone' => '03-1111-2222']);
        $this->actingAs($member, 'web');
        $hash = $this->formHash('/mypage/edit');

        $this->patch('/mypage/update', $this->profileOf($member, ['__form_hash' => $hash, 'email' => 'new@example.com']))
            ->assertRedirect(route('mypage.email'));

        // コードの入力を待つ間に、スタッフが電話番号を直した
        Member::whereKey($member->id)->update(['phone' => '03-9999-9999']);

        $this->post('/mypage/email/verify', ['code' => $this->lastVerificationCode()])
            ->assertRedirect(route('mypage.edit'))
            ->assertSessionHas('error', self::CHANGED_MESSAGE)
            ->assertSessionHasInput('email', 'new@example.com');

        $this->assertSame(['old@example.com', '03-9999-9999'], [$member->fresh()->email, $member->fresh()->phone]);
    }

    private function profileOf(Member $member, array $override): array
    {
        return $override + [
            'name' => $member->name,
            'kana' => $member->kana,
            'email' => $member->email,
            'phone' => $member->phone,
            'birthday' => $member->birthday?->format('Y-m-d'),
            'prefecture' => $member->prefecture,
            'notice_mail' => $member->notice_mail,
        ];
    }
}
