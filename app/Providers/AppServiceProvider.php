<?php

namespace App\Providers;

use App\Models\BulkMail;
use App\Models\BulkMailTemplate;
use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Inquiry;
use App\Models\Member;
use App\Models\NewsletterSubscriber;
use App\Models\News;
use App\Models\Page;
use App\Models\Staff;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * アプリ全体の設定を、起動のときに行う。書くのは、このサイトで決めるものだけ。
 * ログインの記録・信頼するプロキシ・管理画面の回数の制限など、どのサイトでも同じになるものは、
 * フレームワークのNeobitServiceProviderが行う。
 */
class AppServiceProvider extends ServiceProvider
{
    /** 起動のときの設定 */
    public function boot(): void
    {
        // サイトの各所で使う、モデルの短縮名を登録する。ここで決めた名前を、DBの「誰の行か」の列
        // （authenticatable_type）・操作ログの種類・非公開のアップロードファイルのURL・
        // セッションやログに残す種類の名前に使う。クラス名のままだと、名前空間を変えたときに
        // DBの値も直すことになるため。載っていないモデルを使うと例外で止まるので、
        // モデルを足したら必ずここにも足す。
        Relation::enforceMorphMap([
            'member' => Member::class,
            'staff' => Staff::class,
            'inquiry' => Inquiry::class,
            'news' => News::class,
            'page' => Page::class,
            'bulk_mail' => BulkMail::class,
            'bulk_mail_template' => BulkMailTemplate::class,
            'newsletter_subscriber' => NewsletterSubscriber::class,
            'category' => Category::class,
            // 企業会員。企業と、ログインする担当者
            'company' => Company::class,
            'company_user' => CompanyUser::class,
        ]);

        // 一斉メールを送る速さの制限。App\Jobs\SendBulkMailのRateLimitedが使う
        RateLimiter::for('bulk-mail', fn () => Limit::perMinute(config('site_bulk_mail.per_minute')));
    }
}
