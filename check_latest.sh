#!/bin/bash
# memsys のサーバーへ送ったファイルが最新版かどうかを確かめる。
# Laravel プロジェクトのルート（artisan のあるディレクトリ）で実行する。
#   bash check_latest.sh
#
# 確かめるのは次の2つ。
# 1. パッケージ化（共通部品を packages/neobit/core へ移した作業）などで消したファイルが、残っていないこと。
#    古いマイグレーションが残っていると、サーバーの状態によっては migrate で流れて、
#    フレームワークのマイグレーションとぶつかる
# 2. 最新の版にしか無い記述があること
ng=0

has() {  # has ファイル 文字列 … ファイルに文字列が含まれていればOK
    if [ ! -f "$1" ]; then
        echo "NG  $1（ファイルがありません）"; ng=1
    elif grep -qF -- "$2" "$1"; then
        echo "OK  $1"
    else
        echo "NG  $1（古い版です）"; ng=1
    fi
}

lacks() {  # lacks ファイル 文字列 … ファイルに文字列が含まれていなければOK
    if [ ! -f "$1" ]; then
        echo "NG  $1（ファイルがありません）"; ng=1
    elif grep -qF -- "$2" "$1"; then
        echo "NG  $1（古い版です）"; ng=1
    else
        echo "OK  $1"
    fi
}

gone() {  # gone ファイル … ファイル自体が無ければOK（移動・削除したファイル用）
    if [ -e "$1" ]; then
        echo "NG  $1（削除し忘れです）"; ng=1
    fi
}

gone_dir() {  # gone_dir ディレクトリ … 中にファイルが1つも無ければOK
    if [ -d "$1" ] && [ -n "$(find "$1" -type f -print -quit)" ]; then
        echo "NG  $1（中のファイルの削除し忘れです）"; ng=1
    fi
}

# ---- 1. 消したファイルが残っていないこと ----
# 問題が無いものは、数が多いので1行ずつは出さない

# 共通部品は、ディレクトリごとフレームワークへ移した
gone_dir app/Support

# フレームワークへ移した、アプリのそのほかのファイル
for f in \
    app/Console/Commands/CleanupTemporaryData.php \
    app/Console/Commands/ReportOperationLogs.php \
    app/Console/Commands/ResetTwoFactor.php \
    app/Console/Commands/SetNextId.php \
    app/Enums/CodeTableEnum.php \
    app/Enums/CodeType.php \
    app/Enums/CsvEncoding.php \
    app/Enums/CsvImportMode.php \
    app/Enums/LoginIdType.php \
    app/Enums/OperationLogAction.php \
    app/Enums/SpamCheckResult.php \
    app/Enums/TwoFactorMethod.php \
    app/Http/Controllers/Admin/CodeController.php \
    app/Http/Controllers/UploadedFileController.php \
    app/Http/Middleware/AjaxFormResponse.php \
    app/Http/Middleware/NormalizeInput.php \
    app/Http/Middleware/RestrictAdminAccess.php \
    app/Http/Middleware/RestrictSiteAccess.php \
    app/Http/Middleware/SecurityHeaders.php \
    app/Mail/TemplatedMail.php \
    app/Models/Code.php \
    app/Models/CsvDownloadLog.php \
    app/Models/CsvImportLog.php \
    app/Models/OperationLog.php \
    app/Models/Passkey.php \
    app/Models/TeamInvitation.php \
    app/Models/TrustedDevice.php \
    app/Models/TwoFactorBackupCode.php \
    app/Models/TwoFactorSecret.php \
    app/Rules/HiraganaRule.php \
    app/Rules/KatakanaRule.php \
    app/Rules/PhoneNumberRule.php \
    app/Rules/SameCountAsRule.php \
    app/helpers.php \
    resources/css/app.css \
    resources/css/wysiwyg_suneditor_content.css \
    resources/js/ajax_upload.js \
    resources/js/app.js \
    resources/js/code_editor.js \
    resources/js/passkeys.js \
    resources/js/upload_request.js \
    resources/js/wysiwyg_summernote.js \
    resources/js/wysiwyg_suneditor.js \
    resources/views/_ajax_upload_block.blade.php \
    resources/views/_ajax_upload_group.blade.php \
    resources/views/_confirm_hidden.blade.php \
    resources/views/_passkey_suggest.blade.php \
    resources/views/_passkeys.blade.php \
    resources/views/_spam_guard.blade.php \
    resources/views/_two_factor.blade.php \
    resources/views/_two_factor_backup_code_form.blade.php \
    resources/views/_two_factor_backup_codes.blade.php \
    resources/views/_two_factor_manage.blade.php \
    resources/views/_two_factor_reset.blade.php \
    resources/views/admin/codes/index.blade.php \
    resources/views/admin/csv_import/confirm.blade.php \
    resources/views/admin/csv_import/form.blade.php \
    resources/views/admin/too_many_requests.blade.php \
    resources/views/mail/_raw_html.blade.php \
    resources/views/mail/_raw_text.blade.php \
    resources/views/maintenance.blade.php
do
    gone "$f"
done

# フレームワークへ集めた、共通のテーブルのマイグレーション
for f in \
    database/migrations/2026_09_27_110000_create_trusted_devices_table.php \
    database/migrations/2026_09_27_110001_create_two_factor_backup_codes_table.php \
    database/migrations/2026_09_29_100000_create_t_csv_download_logs_table.php \
    database/migrations/2026_09_30_100000_create_t_csv_import_logs_table.php \
    database/migrations/2026_10_01_100000_create_passkeys_table.php \
    database/migrations/2026_10_01_110000_create_t_codes_table.php \
    database/migrations/2026_10_04_160000_create_t_operation_logs_table.php \
    database/migrations/2026_10_05_172426_create_t_company_invitations_table.php \
    database/migrations/2026_10_11_132351_add_totp_to_t_members_and_t_company_users_table.php \
    database/migrations/2026_10_11_154809_create_two_factor_secrets_table.php \
    database/migrations/2026_10_11_180000_rename_log_tables.php \
    database/migrations/2026_10_12_100000_store_operation_log_detail_as_unicode.php \
    database/migrations/2026_10_12_110000_rename_company_invitations_to_team_invitations.php \
    database/migrations/2026_10_12_120000_add_inviter_to_team_invitations_table.php
do
    gone "$f"
done

# フレームワークの中で消したファイル
gone packages/neobit/core/src/Security/AllowedIps.php
gone packages/neobit/core/src/Models/OperationLogSubjectModel.php
gone packages/neobit/core/src/Rules/MaxUploadCountRule.php
gone packages/neobit/core/resources/views/_ajax_upload_group.blade.php
gone packages/neobit/core/src/Crud/RepeatableGroup.php
gone packages/neobit/core/src/Crud/RepeatableGroupDefinitions.php
gone packages/neobit/core/src/Http/PublicScriptResponse.php
gone packages/neobit/core/src/Http/Controllers/PublicFileController.php
# robots.txtはフレームワークのルートで返すので、ファイルがあるとApacheがそちらを返してしまう
gone public/robots.txt

# フレームワークへ移した操作ログの画面と、名前を変えた列挙型
gone app/Http/Controllers/Admin/OperationLogController.php
gone app/Enums/OperationLogSubject.php
gone app/Enums/OperationLogModel.php
gone_dir resources/views/admin/operation_logs

# フレームワークへ移した日本語の文言。残っていると、フレームワークで直した文言より優先される
gone lang/ja.json

# 名前の頭にsite_を付けた、案件の設定ファイル
gone config/contact.php
gone config/login.php

# ディレクトリの名前をアンダースコアにそろえ、アップロードの一時ディレクトリをupload_tmpにした。
# basic_authは、移さないとApacheの決まりが目印のファイルを見つけられず、ベーシック認証が外れる
gone_dir storage/app/basic-auth
gone_dir storage/app/file-watch
gone_dir storage/app/private/tmp
# PDFの作業用のディレクトリが、mpdf/mpdfと重なっていた。中はキャッシュなので消してよい
gone_dir storage/framework/mpdf/mpdf

# 最初の版の前に、マイグレーションを作る形だけにまとめた。流した記録は、migrationsテーブルから人が消す
for f in \
    packages/neobit/core/database/migrations/2026_10_15_000000_create_ip_blocks_table.php \
    packages/neobit/core/database/migrations/2026_10_16_000000_create_settings_table.php \
    packages/neobit/core/database/migrations/2026_10_21_000000_rename_sort_order_to_seq_on_code_tables_table.php \
    packages/neobit/core/database/migrations/2026_10_25_000000_create_seo_metas_table.php \
    packages/neobit/core/database/migrations/2026_10_27_000000_create_redirects_table.php \
    packages/neobit/core/database/migrations/2026_10_28_000000_create_basic_auth_users_table.php \
    packages/neobit/core/database/migrations/2026_11_05_000000_rename_columns_on_neobit_core_tables.php \
    database/migrations/2026_09_27_100001_drop_withdrawn_at_from_t_members_table.php \
    database/migrations/2026_09_30_100001_change_original_name_nullable_on_t_news_attachments_table.php \
    database/migrations/2026_10_03_163426_add_photo_to_t_members_table.php \
    database/migrations/2026_10_03_165725_move_inquiry_attach_files_to_private_disk.php \
    database/migrations/2026_10_03_174749_add_members_only_to_t_news_table.php \
    database/migrations/2026_10_03_174750_move_news_files_to_private_disk.php \
    database/migrations/2026_10_03_193327_add_publish_period_to_t_news_table.php \
    database/migrations/2026_10_04_181114_add_staff_memo_to_t_members_table.php \
    database/migrations/2026_10_05_131909_add_legacy_password_to_t_members_table.php \
    database/migrations/2026_10_07_023841_add_notice_mail_to_t_members_table.php \
    database/migrations/2026_10_12_130000_add_unique_email_to_t_company_users_table.php \
    database/migrations/2026_10_21_000000_rename_columns_on_t_news_attachments_table.php \
    database/migrations/2026_10_21_100000_rename_display_order_to_seq_on_t_categories_table.php \
    database/migrations/2026_10_21_200000_rename_display_order_to_seq_on_news_child_tables.php \
    database/migrations/2026_10_21_300000_drop_seq_on_t_news_attachments_table.php \
    database/migrations/2026_11_05_000000_rename_columns_on_member_tables.php
do
    gone "$f"
done

# 訪問者の側の画面は、丸ごとの HTML に _common_ の部品を取り込む形にした
gone resources/views/layouts/app.blade.php
gone resources/views/layouts/company.blade.php

# npm と Vite をやめ、JS・CSS はビルドせずに public/vendor/pkg から読み込む。node_modules と public/build は、サーバーで作っていたもの
gone package.json
gone package-lock.json
gone vite.config.js
gone packages/neobit/core/src/Operations/AssetRebuilder.php
gone packages/neobit/core/config/neobit/rebuild.php
gone packages/neobit/core/resources/js/upload_request.js
gone_dir resources/js
gone_dir node_modules
gone_dir public/build

# 名前を変えた・まとめた・使わなくなったファイル。設定は config/neobit.php にまとめ、企業の担当者へのメールのテンプレートは頭を company_user_ にしてある
for f in \
    .ai/guidelines/neobit-framework.md \
    AGENTS.md \
    app/Http/Controllers/Admin/TwoFactorChallengeController.php \
    app/Http/Controllers/LoginVerificationController.php \
    app/Models/CompanyInvitation.php \
    config/cleanup.php \
    config/form.php \
    config/members.php \
    config/upload.php \
    resources/css/wysiwyg_ckeditor_content.css \
    resources/mail-templates/company_invitation.blade.php \
    resources/mail-templates/company_password_changed.blade.php \
    resources/mail-templates/company_profile_changed.blade.php \
    resources/mail-templates/company_verification_code.blade.php \
    resources/views/admin/auth/two-factor-challenge.blade.php \
    resources/views/admin/auth/two-factor-setup.blade.php \
    tools/table2rules.php \
    packages/neobit/core/config/cleanup.php \
    packages/neobit/core/config/neobit.php \
    packages/neobit/core/config/upload.php \
    packages/neobit/core/docs/guide.md \
    packages/neobit/core/docs/setup.md \
    packages/neobit/core/docs/table-model.md \
    packages/neobit/core/docs/transaction.md \
    packages/neobit/core/gate.php \
    packages/neobit/core/src/Console/CheckGate.php \
    packages/neobit/core/src/Console/WatchFiles.php \
    packages/neobit/core/src/Csv/CsvReader.php \
    packages/neobit/core/src/Security/Gate.php \
    packages/neobit/core/src/Security/GateState.php \
    packages/neobit/core/src/Team/TeamInvitationRelation.php \
    packages/neobit/core/stubs/config/cleanup.php \
    packages/neobit/core/stubs/config/upload.php
do
    gone "$f"
done
gone_dir packages/neobit/core/docs/guide

echo "--  消したファイルの確認を終えました（NG が無ければ、残っていません）"

# ---- 2. 最新の版であること ----

# フレームワーク。composer install が済み、vendor/ の下にリンクができていること
has   vendor/neobit/core/composer.json                                  '"name": "neobit/core"'
has   packages/neobit/core/src/Mail/MailTemplate.php                    'private static function locate('
lacks packages/neobit/core/src/NeobitServiceProvider.php                'neobit-mail-templates'
has   packages/neobit/core/src/NeobitServiceProvider.php                'Publish::class'
has   packages/neobit/core/src/Console/Publish.php                      'neobit:publish'
has   packages/neobit/core/src/Operations/PackagePublisher.php          'final class PackagePublisher'
has   packages/neobit/core/src/Code/CodeTable.php                       "'operation_log_action' => [OperationLog::class, 'actionOptions']"
has   packages/neobit/core/src/Models/OperationLog.php                  'public static function actionOptions('
has   packages/neobit/core/src/Http/Controllers/CodeTableController.php "config('neobit.code_table.db'"
has   packages/neobit/core/src/Security/IpBlocker.php                   'final class IpBlocker'
has   packages/neobit/core/src/Security/AccessRestriction.php           'final class AccessRestriction'
has   packages/neobit/core/src/Http/Controllers/OperationLogController.php 'private function indexRoute()'
has   packages/neobit/core/src/Models/OperationLogNamedModel.php        'interface OperationLogNamedModel'
has   packages/neobit/core/src/Pdf/PdfDownload.php                      'private function downloadPdfOnSheet('
has   packages/neobit/core/src/Upload/UploadFieldDefinitions.php        'final class UploadFieldDefinitions'
has   packages/neobit/core/resources/js/ajax_upload.js                  'repeatable:add-row'
has   packages/neobit/core/src/Http/Middleware/RunScheduleOnRequest.php 'class RunScheduleOnRequest'
has   packages/neobit/core/src/Operations/RequestScheduler.php          'final class RequestScheduler'
has   packages/neobit/core/src/Operations/TemporaryDataCleaner.php      'public static function allExclusively('
has   packages/neobit/core/src/Operations/TemporaryDataCleaner.php      'public static function oldJobBatches('
has   packages/neobit/core/config/neobit/schedule.php                   "'cron_enabled'"
has   app/Http/Controllers/Admin/NewsController.php                     "'attach.*.file' => ['type' => UploadType::File]"
has   packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php "Schema::create('settings'"
has   packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php "Schema::create('ip_blocks'"
has   packages/neobit/core/config/neobit/code_table.php                 "'enum_namespaces'"
has   packages/neobit/core/stubs/config/neobit.php                      "'code_table' => ["
has   packages/neobit/core/stubs/config/neobit.php                      "// 'ip_block_watch_count' => 30,"
has   packages/neobit/core/resources/mail-templates/verification_code.blade.php '【{!! $site_name !!}】'
has   packages/neobit/core/resources/js/global.js                       'ajax_submit'
has   packages/neobit/core/resources/css/global.css                     '.invalid-feedback:not(:empty)'
has   packages/neobit/core/resources/css/global.css                     '.form-select:disabled'
has   public/vendor/pkg/css/global.css                                  '.form-select:disabled'
has   resources/mail-templates/password_changed.blade.php               '管理画面から変更されました'
lacks packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php 'OLD_CODE_TABLE'

# アプリ
has   public/vendor/pkg/js/global.js                                    'window.postUploadFile'
has   packages/neobit/core/resources/views/admin/ip_blocks/index.blade.php "asset_ts('vendor/pkg/js/ip_block.js')"
has   packages/neobit/core/src/Http/FrameworkMiddleware.php             'public static function register('
has   bootstrap/app.php                                                 'FrameworkMiddleware::register('
has   bootstrap/app.php                                                 'FrameworkMiddleware::loginRedirects('
has   routes/admin.php                                                  'FrameworkRoutes::ipBlocks'
has   routes/admin.php                                                  'FrameworkRoutes::accessRestriction'
has   resources/pdf-sheets/resume_a4.pdf                                '%PDF'
has   routes/admin.php                                                  'FrameworkRoutes::operationLogs'
has   config/neobit.php                                                 "'operation_log' => ["
has   resources/views/layouts/admin.blade.php                           "asset_ts('vendor/pkg/css/global.css')"
has   resources/views/_common_head.blade.php                            "asset_ts('vendor/pkg/css/global.css')"
has   resources/views/company/_common_head.blade.php                    "asset_ts('vendor/pkg/css/global.css')"
has   config/neobit.php                                                 "'code_table' => ["
lacks config/neobit.php                                                 'code_table_merge'
has   app/Models/Staff.php                                              'public static function nameOptions('
lacks config/app.php                                                    'admin_requests_per_minute'
lacks config/logging.php                                                'operation_report_thresholds'
has   resources/mail-templates/member_verification_code.blade.php       '【{!! $site_name !!}】'
has   resources/mail-templates/error_notify.blade.php                   '【要確認：{!! $site_name !!}】'
has   neobit-publish.json                                               '"config/neobit.php"'
has   config/neobit.php                                                 "// 'ip_block_watch_count' => 30,"
has   routes/admin.php                                                  'FrameworkRoutes::codes'
has   app/Http/Controllers/ContactController.php                        'catch (MailTemplateException'
has   config/neobit.php                                                 'BulkMailCleanup::class'
has   routes/admin.php                                                  'bulk-mails.failedCsv'
has   app/Rules/MailDomainRule.php                                      'class MailDomainRule'
has   config/site_bulk_mail.php                                         "'check_domain'"
has   config/mail.php                                                   "'return_path'"
has   app/Services/NewsletterSubscription.php                           'final class NewsletterSubscription'
has   routes/admin.php                                                  'newsletter-subscribers.index'
has   packages/neobit/core/src/Auth/LoginVerificationCode.php           '?string $purposeLabel = null'
has   packages/neobit/core/src/Crud/ChildTables.php                 'trait ChildTables'
has   packages/neobit/core/src/Crud/ChildTables.php                 'private function childTableRelation('
has   packages/neobit/core/src/Crud/ChildTableDefinitions.php     "'fixed'と'max'を同時に書けません"
has   packages/neobit/core/resources/views/_repeatable_group.blade.php  'data-fixed'
has   packages/neobit/core/resources/js/repeatable_group.js             'group.dataset.fixed'
has   app/Http/Controllers/Admin/NewsController.php                     "'fixed' => 4"
has   packages/neobit/core/src/Crud/ChildTableDefinitions.php     "'initial'と'fixed'を同時に書けません"
has   database/migrations/2026_10_25_000000_create_t_member_careers_table.php "Schema::create('t_member_careers'"
has   app/Models/MemberCareer.php                                       'class MemberCareer'
has   app/Http/Controllers/MypageController.php                         'deleteChildTables($member)'
has   resources/views/_member_career_row.blade.php                      'careers_content[]'
has   resources/views/pdf/resume_on_sheet.blade.php                     '$firstPageRows = 15'
has   packages/neobit/core/src/Csv/CsvColumnSet.php                     'private function readChildGroup('
has   packages/neobit/core/src/Csv/CsvRead.php                          'private function checkCsvImportRequiredUploads('
has   packages/neobit/core/src/Crud/ChildTables.php                     'private function childTableImportedFileValue('
has   packages/neobit/core/src/Seo/Seo.php                              'final class Seo'
has   packages/neobit/core/src/helpers.php                              "function_exists('seo')"
has   packages/neobit/core/resources/views/_seo_head.blade.php          'twitter:card'
has   resources/views/_common_head.blade.php                            "@include('neobit::_seo_head')"
has   packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php "Schema::create('seo_metas'"
has   packages/neobit/core/src/Seo/SeoFields.php                        'trait SeoFields'
has   packages/neobit/core/src/Crud/FormFlow.php                        'saveSeoFields'
has   packages/neobit/core/resources/views/_seo_fields.blade.php        'seo_noindex'
has   app/Http/Controllers/Admin/NewsController.php                     '$this->seoRules()'
has   packages/neobit/core/src/Rules/SlugRule.php                       'class SlugRule'
has   packages/neobit/core/src/Rules/NotReservedPathRule.php            'class NotReservedPathRule'
has   routes/pages.php                                                  'SlugRule::NESTED_PATTERN'
lacks app/Models/Page.php                                               'isReservedSlug'
has   packages/neobit/core/src/Http/Controllers/SitemapController.php   'class SitemapController'
has   packages/neobit/core/src/Http/Controllers/RobotsController.php    'class RobotsController'
has   packages/neobit/core/routes/web.php                               'seo.sitemap'
has   config/neobit.php                                                 "'sitemap_models'"
has   packages/neobit/core/src/Seo/SeoSettings.php                      'final class SeoSettings'
has   packages/neobit/core/src/Http/Controllers/SeoSettingsController.php 'class SeoSettingsController'
has   packages/neobit/core/resources/views/admin/seo_settings/index.blade.php 'site_verification'
has   packages/neobit/core/resources/views/_seo_head.blade.php          'google-site-verification'
has   packages/neobit/core/src/Seo/Seo.php                              'IMAGE_URL_PATTERN'
has   routes/admin.php                                                  'FrameworkRoutes::seoSettings'
has   config/neobit.php                                                 "'page_routes'"
has   resources/views/admin/_menu.blade.php                             'admin.seo-settings.index'
has   packages/neobit/core/src/Seo/SeoArticle.php                       'interface SeoArticle'
has   packages/neobit/core/src/Seo/Seo.php                              'public static function breadcrumb('
has   packages/neobit/core/resources/views/_breadcrumbs.blade.php       'breadcrumb-item'
has   packages/neobit/core/resources/views/_seo_head.blade.php          'application/ld+json'
has   resources/views/welcome.blade.php                                 "@include('neobit::_breadcrumbs')"
has   app/Models/News.php                                               'implements SeoArticle'
has   app/Http/Controllers/PageController.php                           '$parentSlugs'
has   packages/neobit/core/config/neobit/seo.php                        "'organization_logo_url'"
has   packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php "Schema::create('redirects'"
has   packages/neobit/core/src/Seo/RedirectResolver.php                 'final class RedirectResolver'
has   packages/neobit/core/src/Seo/RedirectChecker.php                  'final class RedirectChecker'
has   packages/neobit/core/src/Http/Middleware/ApplyRedirects.php       'class ApplyRedirects'
has   packages/neobit/core/src/Http/Controllers/RedirectController.php  'class RedirectController'
has   packages/neobit/core/resources/js/redirects.js                    'data-redirect-row'
has   packages/neobit/core/resources/views/admin/redirects/index.blade.php "asset_ts('vendor/pkg/js/redirects.js')"
has   routes/admin.php                                                  'FrameworkRoutes::redirects'
has   packages/neobit/core/src/NeobitServiceProvider.php                "'redirect' => Redirect::class"
has   packages/neobit/core/src/NeobitServiceProvider.php                'Passkeys::ignoreRoutes()'
lacks app/Providers/AppServiceProvider.php                              'Event::listen('
has   config/neobit.php                                                 "'redirects' => true"
has   packages/neobit/core/database/migrations/2026_10_13_000000_create_neobit_core_tables.php "Schema::create('basic_auth_users'"
has   packages/neobit/core/src/Security/BasicAuth.php                   'final class BasicAuth'
has   packages/neobit/core/src/Http/Controllers/BasicAuthController.php 'class BasicAuthController'
has   routes/admin.php                                                  'FrameworkRoutes::basicAuth'
has   resources/views/admin/_menu.blade.php                             'admin.basic-auth.index'
has   packages/neobit/core/src/Http/Middleware/NoIndexHeader.php        'class NoIndexHeader'
has   packages/neobit/core/src/Security/FileWatcher.php                 'function applyApproval'
has   config/view.php                                                   'cache/views'
has   packages/neobit/core/src/Mail/MailTemplate.php                    'Blade::compileString'
has   set_permissions.sh                                                'bootstrap/cache/views に書けない'
has   packages/neobit/core/src/Http/Controllers/FileWatchController.php 'class FileWatchController'
has   packages/neobit/core/resources/views/admin/file_watch/index.blade.php '現在のチェック状況です'
has   packages/neobit/core/resources/views/admin/file_watch/_list.blade.php 'kindLabels'
has   packages/neobit/core/resources/mail-templates/file_watch_approved.blade.php 'さんがサイトの変更内容を承認しました'
has   packages/neobit/core/src/Console/FileWatch.php                   '{--approve'
has   routes/admin.php                                                  'FrameworkRoutes::fileWatch'
has   packages/neobit/core/src/Console/FileWatch.php                   '{--accept'
has   packages/neobit/core/resources/mail-templates/file_watch_alert.blade.php 'ファイルの改ざんを検知しました'
has   packages/neobit/core/src/Operations/OperationLogReport.php       'fileUpdates'
has   packages/neobit/core/src/Routing/FrameworkRoutes.php              "prefix(config('neobit.route.admin_path'))"
has   bootstrap/app.php                                                 'FrameworkRoutes::admin('
lacks bootstrap/app.php                                                 "'admin/*'"
lacks config/neobit.php                                                 "'robots_disallow' => ['/admin'"
# 末尾の/を外す働きは、ミドルウェア（ApplyRedirects）へ移した。残っていると、末尾が/の古いURLに当たらない
lacks public/.htaccess                                                  'Redirect Trailing Slashes'
has   packages/neobit/core/src/Crud/FormFlow.php                        'saveChildTables'
has   packages/neobit/core/resources/js/repeatable_group.js             'repeatable_template'
has   resources/views/admin/news/create.blade.php                       "asset_ts('vendor/pkg/js/repeatable_group.js')"
has   app/Http/Controllers/Admin/NewsController.php                     'CHILD_TABLES'
has   packages/neobit/core/src/Csv/CsvWriter.php                       'final class CsvWriter'
has   packages/neobit/core/src/Csv/CsvDownload.php                     'CsvWriter::download('
has   packages/neobit/core/resources/js/repeatable_group.js             'repeatable:add-row'
has   app/Models/NewsAttachment.php                                     "'file_origin'"
has   resources/views/admin/news/_attach_row.blade.php                  "'field' => 'attach_file'"
has   packages/neobit/core/src/Models/Code.php                          "'seq'"
has   app/Models/Category.php                                           "'seq'"
has   packages/neobit/core/resources/js/repeatable_group.js             'repeatable:remove-row'
has   packages/neobit/core/resources/views/_repeatable_group.blade.php  'data-files-only'
has   packages/neobit/core/src/Crud/ChildTableDefinitions.php     "'delete_insert'"
has   packages/neobit/core/src/Crud/ChildTables.php                 '作り直す保存。今の行は下でまとめて消す'
has   app/Http/Controllers/Admin/NewsController.php                     "'delete_insert' => true"
has   packages/neobit/core/src/Rules/UploadRequiredRule.php             'class UploadRequiredRule'
has   packages/neobit/core/src/Crud/FormFlow.php                        'requiredUploadRules'
has   packages/neobit/core/resources/views/_ajax_upload_block.blade.php 'errorKey'
has   app/Http/Controllers/Admin/NewsController.php                     "News::LIST_IMAGE_WIDTH, 'required' => true"
has   packages/neobit/core/src/Console/FileWatch.php                   'error_notify.handler_with.to'
has   packages/neobit/core/src/Security/BasicAuth.php                   'InvalidArgumentException'
has   packages/neobit/core/resources/mail-templates/file_watch_alert.blade.php '許可されていないアップロードファイル'
has   packages/neobit/core/src/Http/PublicFiles.php                     'public static function serve('
has   packages/neobit/core/src/Http/PublicFiles.php                     'INCLUDE_EXTENSIONS'
has   public/.htaccess                                                  '\.(s?html?|php)$'
lacks packages/neobit/core/routes/web.php                               'PublicFileController'
# 実在するディレクトリのURLで/を外すと、Apacheが付け直し、転送が終わらない
has   packages/neobit/core/src/Seo/RedirectResolver.php                 '! is_dir(public_path($path))'
has   packages/neobit/core/src/Http/Middleware/ApplyRedirects.php       'RedirectResolver::trimsTrailingSlash'
has   packages/neobit/core/src/Http/Controllers/RedirectController.php  'RedirectResolver::trimsTrailingSlash'
lacks packages/neobit/core/src/Seo/RedirectChecker.php                  'conflictingRoutes'
lacks app/Http/Controllers/PageController.php                           'PublicFileController'
has   public/index.php                                                  'PublicFiles::serve(__DIR__'
has   public/index.php                                                  '$app->handleRequest(Request::capture());'
has   packages/neobit/core/src/Security/Gatekeeper.php                  'public const SECURITY_HEADERS'
has   packages/neobit/core/src/Security/Gatekeeper.php                  'function afterEntry('
has   packages/neobit/core/src/Http/Middleware/SecurityHeaders.php      'Gatekeeper::SECURITY_HEADERS'
has   public/.htaccess                                                  'RewriteRule ^index\.php$ - [L]'
has   set_permissions.sh                                                'set_permissions.writable'
has   set_permissions.writable                                          '# public/wp-content/uploads'
has   packages/neobit/core/gatekeeper.php                               "is_file(__DIR__.'/src/Security/Gatekeeper.php')"
lacks packages/neobit/core/src/Security/Gatekeeper.php                  "state['admin']['ips']"
has   packages/neobit/core/src/Security/GatekeeperState.php             'function watchWordPress'
has   packages/neobit/core/src/Console/CheckGatekeeper.php              'function checkWordPress'
has   packages/neobit/core/src/Security/IpBlocker.php                   'GatekeeperState::exportOrReport'
has   packages/neobit/core/src/Security/AccessRestriction.php           'GatekeeperState::exportOrReport'
has   packages/neobit/core/src/Security/AccessRestriction.php           'SITE_TEXT_KEY'
has   packages/neobit/core/resources/views/admin/access_restriction/index.blade.php '管理画面の存在を隠す'
has   packages/neobit/core/src/Http/Middleware/RejectBlockedIp.php      'GatekeeperState::watchWordPress'
has   packages/neobit/core/src/Http/Middleware/RestrictSiteAccess.php   'Gatekeeper::opensSite'
has   public/index.php                                                  'is_file($neobitGatekeeper'
has   packages/neobit/core/src/NeobitServiceProvider.php                'config/neobit/{$section}.php'
has   packages/neobit/core/stubs/config/neobit.php                      "'wordpress' => ["
has   packages/neobit/core/src/Models/Setting.php                       "'value' => 'json:unicode'"
has   packages/neobit/core/src/Models/Code.php                          "'label'"
has   packages/neobit/core/src/Security/IpBlocker.php                   'function changeExpiry'
has   packages/neobit/core/src/Seo/SeoFields.php                        "'seo_image_url' => 'image_url'"
has   app/Enums/CompanyStatus.php                                       'case Suspended = 9;'
has   app/Models/Member.php                                             "'birthday'"
has   database/migrations/2026_09_23_190005_create_t_members_table.php  "date('birthday')"
has   database/migrations/2026_09_23_190008_create_t_categories_table.php "unsignedInteger('seq')"
has   database/migrations/2026_09_23_190011_create_t_news_attachments_table.php "'file_origin'"
has   database/migrations/2026_10_05_145301_create_t_companies_table.php "'ceo_name'"
has   resources/views/layouts/admin.blade.php                           'bootstrap-icons@1.11.3'
has   resources/views/admin/_menu.blade.php                             'bi-house-door'
has   packages/neobit/core/src/Operations/ViewRebuilder.php             'final class ViewRebuilder'
has   packages/neobit/core/src/Console/Rebuild.php                      'neobit:rebuild'
has   packages/neobit/core/src/Console/Rebuild.php                      '{--force'
has   packages/neobit/core/src/Operations/ViewRebuilder.php             'VIEWS_DIR_MODE'
has   packages/neobit/core/src/Console/StatusLines.php                  'trait StatusLines'
has   packages/neobit/core/src/Console/Rebuild.php                      'use StatusLines'
has   packages/neobit/core/src/Console/Publish.php                      'use StatusLines'
lacks config/neobit.php                                                 "'rebuild' => ["
lacks public/.htaccess                                                  'build/manifest'
has   public/.htaccess                                                  'AddCharset UTF-8 .css .js'
has   packages/neobit/core/src/Operations/PackagePublisher.php          'function publicAssetContents'
lacks public/vendor/pkg/js/global.js                                    'Neobit'
lacks public/vendor/pkg/js/ajax_upload.js                               'Neobit'
lacks public/vendor/pkg/js/admin_layout.js                              'neobit.admin'
lacks resources/views/layouts/admin.blade.php                           'neobit.admin'
has   packages/neobit/core/src/Operations/PackagePublisher.php          "ASSET_DIR = 'vendor/pkg'"
has   resources/views/_common_head.blade.php                            "asset_ts('vendor/pkg/js/global.js')"
has   config/view.php                                                   'check_cache_timestamps'
has   packages/neobit/core/src/Security/BasicAuth.php                   "'app/basic_auth'"
has   packages/neobit/core/src/Security/FileWatcher.php                 "'app/file_watch/approval.json'"
has   packages/neobit/core/src/Upload/UploadFilePath.php                "'upload_tmp'"
has   packages/neobit/core/src/Pdf/PdfWriter.php                        "TEMP_DIR = 'framework'"
has   packages/neobit/core/src/Pdf/PdfWriter.php                        'public static function makePdfOnSheet('
has   packages/neobit/core/src/Mail/TemplatedMail.php                   'Attachment::fromData('
has   packages/neobit/core/resources/css/admin.css                      '[data-theme="green"]'
has   packages/neobit/core/resources/js/admin_layout.js                 'nb.admin.theme'
has   resources/views/layouts/admin.blade.php                           'data-nb-sidebar-toggle'
has   resources/views/layouts/admin.blade.php                           'data-nb-font-size-select'
has   resources/views/admin/_menu.blade.php                             'name="nb-menu"'
has   resources/views/layouts/admin.blade.php                           "asset_ts('vendor/pkg/js/admin_layout.js')"
lacks packages/neobit/core/resources/views/admin/operation_logs/index.blade.php 'content-width'
has   config/site_contact.php                                           "'staff_email'"
has   config/site_login.php                                             "'identity_check_column'"
has   packages/neobit/core/config/neobit/site.php                       "env('SITE_NAME'"
has   packages/neobit/core/config/neobit/auth.php                       "'legacy_passwords'"
has   packages/neobit/core/src/Auth/LegacyPasswordUserProvider.php      "'neobit.auth.legacy_passwords.'"
lacks config/app.php                                                    "'site_name'"
lacks config/mail.php                                                   'bulk_per_minute'
has   packages/neobit/core/config/neobit/security.php                   "'maintenance_open_paths'"
has   config/neobit.php                                                 "'maintenance_open_paths'"
lacks bootstrap/app.php                                                 'RestrictSiteAccess::except('
has   packages/neobit/core/resources/views/admin/access_restriction/index.blade.php '管理画面を開けるIPアドレス'
has   packages/neobit/core/resources/views/layouts/error.blade.php      "@yield('heading')"
has   packages/neobit/core/resources/views/maintenance.blade.php        "@extends('neobit::layouts.error')"
has   packages/neobit/core/resources/error_views/errors/404.blade.php   'ページが見つかりません'
has   packages/neobit/core/resources/error_views/errors/419.blade.php   '有効期限が切れました'
has   packages/neobit/core/resources/error_views/errors/4xx.blade.php   'getStatusCode()'
has   packages/neobit/core/resources/error_views/errors/5xx.blade.php   'getStatusCode()'
has   packages/neobit/core/src/NeobitServiceProvider.php                "'/resources/error_views'"
has   packages/neobit/core/src/Http/Controllers/HealthCheckController.php 'class HealthCheckController'
has   packages/neobit/core/src/Routing/FrameworkRoutes.php              'public static function health('
has   bootstrap/app.php                                                 "FrameworkRoutes::health('/up')"
lacks bootstrap/app.php                                                 "health: '/up',"
has   packages/neobit/core/src/Crud/FormFlow.php                        'private function ensureFormNotChanged('
has   packages/neobit/core/src/Crud/FormFlow.php                        'private function rememberInputPage('
has   packages/neobit/core/src/Upload/HtmlSanitizer.php                 'allowfullscreen'
has   set_permissions.sh                                                '--static-user)'
has   packages/neobit/core/resources/views/_pagination.blade.php        "@include('neobit::_pagination_count')"
has   packages/neobit/core/resources/views/_pagination_count.blade.php  '件中'
has   packages/neobit/core/resources/views/admin/operation_logs/index.blade.php "links('neobit::_pagination')"
has   resources/views/admin/news/index.blade.php                        "links('neobit::_pagination')"
has   resources/views/news/index.blade.php                              "links('neobit::_pagination')"
has   packages/neobit/core/src/Auth/EmailChange.php                     'ensureFormNotChanged('
has   resources/views/admin/news/edit.blade.php                         'name="__form_hash"'
has   resources/views/mypage/edit.blade.php                             'name="__form_hash"'
has   packages/neobit/core/src/Crud/SearchableList.php                  'self::PER_PAGE_OPTIONS'
has   app/Http/Controllers/Admin/MemberController.php                   'private const PER_PAGE_OPTIONS = [20, 50, 100];'
has   resources/views/admin/members/index.blade.php                     'name="perpage"'
lacks app/Http/Controllers/Admin/NewsController.php                     'private const PER_PAGE = '
has   packages/neobit/core/src/helpers.php                              'function asset_ts('
has   packages/neobit/core/src/Security/BasicAuth.php                   'function serverRules('
has   packages/neobit/core/src/Console/BasicAuthRules.php               'class BasicAuthRules'
has   packages/neobit/core/src/NeobitServiceProvider.php                'BasicAuthRules::class'
has   packages/neobit/core/src/Http/Controllers/BasicAuthController.php 'BasicAuth::isInstalled('
lacks packages/neobit/core/src/Routing/FrameworkRoutes.php              "whereIn('area'"
has   packages/neobit/core/resources/views/admin/basic_auth/index.blade.php '出力をApache設定に組み込んでください。'
has   packages/neobit/core/resources/views/admin/basic_auth/index.blade.php 'と、その下には掛けません。'
has   packages/neobit/core/config/neobit/security.php                   "'basic_auth_areas'"
has   config/neobit.php                                                 "'basic_auth_open_paths'"
has   packages/neobit/core/resources/lang/ja/validation.php             'この項目は既に使用されています。'
has   packages/neobit/core/resources/lang/ja.json                       '時間を置いて再度お試しください'
has   packages/neobit/core/src/NeobitServiceProvider.php                'loadJapaneseMessages()'
lacks lang/ja/validation.php                                            'この項目は既に使用されています。'

echo
if [ $ng -eq 0 ]; then
    echo 'すべて最新版です。'
else
    echo '「ファイルがありません」「古い版です」の NG は、そのファイルを送り直してください。'
    echo '「削除し忘れです」の NG は、サーバーからそのファイルを消してください。'
fi
