<?php

namespace Tests\Unit;

use Neobit\Core\Security\Gatekeeper;
use PHPUnit\Framework\TestCase;

/**
 * 入口の見張りの判断（Neobit\Core\Security\Gatekeeper）。Laravelに頼らないので、Laravelを起動せずに確かめる。
 * 訪問者のIPアドレスの求め方が$request->ip()と同じになることは、Laravelを使うTests\Feature\GatekeeperStateTestで確かめる。
 */
class GatekeeperTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /** 判断に使う状態。何も止めず、どちらも制限しない形に、$overridesを重ねる */
    private function state(array $overrides = []): array
    {
        return $overrides + [
            'blocks' => [],
            'site' => ['restricted' => false, 'ips' => []],
            'admin' => ['restricted' => false, 'ips' => []],
            'admin_path' => 'app/admin',
            'site_except' => ['up', 'mail/unsubscribe', 'uploads/*', 'app/admin', 'app/admin/*'],
            'trusted_proxies' => [],
        ];
    }

    public function test_addresses_and_ranges_match_by_their_prefix(): void
    {
        $this->assertTrue(Gatekeeper::inRange('203.0.113.5', ['203.0.113.5']));
        $this->assertTrue(Gatekeeper::inRange('203.0.113.200', ['203.0.113.0/24']));
        $this->assertTrue(Gatekeeper::inRange('10.20.30.40', ['10.16.0.0/12']));
        $this->assertFalse(Gatekeeper::inRange('10.32.0.1', ['10.16.0.0/12']));
        $this->assertTrue(Gatekeeper::inRange('198.51.100.7', ['0.0.0.0/0']));
        $this->assertTrue(Gatekeeper::inRange('2001:db8:1:2::10', ['2001:db8:1:2::/64']));
        $this->assertFalse(Gatekeeper::inRange('2001:db8:1:3::1', ['2001:db8:1:2::/64']));

        // IPv4とIPv6は互いに当たらない。正しくない形は、当たらないものとして読み飛ばす
        $this->assertFalse(Gatekeeper::inRange('203.0.113.5', ['::/0']));
        $this->assertFalse(Gatekeeper::inRange('203.0.113.5', ['*', 'not-an-ip', '203.0.113.0/33']));
        $this->assertFalse(Gatekeeper::inRange('', ['0.0.0.0/0']));
    }

    public function test_blocks_end_at_their_time(): void
    {
        $blocks = [['203.0.113.5', self::NOW + 60], ['198.51.100.0/24', null]];

        $this->assertTrue(Gatekeeper::isBlocked($blocks, '203.0.113.5', self::NOW));
        $this->assertFalse(Gatekeeper::isBlocked($blocks, '203.0.113.5', self::NOW + 60));
        $this->assertTrue(Gatekeeper::isBlocked($blocks, '198.51.100.99', self::NOW + 999999));
        $this->assertFalse(Gatekeeper::isBlocked($blocks, '192.0.2.1', self::NOW));
    }

    public function test_blocked_address_gets_not_found_everywhere(): void
    {
        $state = $this->state(['blocks' => [['203.0.113.5', null]]]);

        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '203.0.113.5', '/', self::NOW));
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '203.0.113.5', 'up', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '198.51.100.7', '/', self::NOW));
    }

    public function test_site_restriction_shows_maintenance_except_on_open_paths(): void
    {
        $state = $this->state(['site' => ['restricted' => true, 'ips' => ['203.0.113.10']]]);

        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, '198.51.100.7', '/', self::NOW));
        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, '198.51.100.7', 'column/1', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '203.0.113.10', '/', self::NOW));

        // 制限を掛けないURLと、管理画面の下は通す
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '198.51.100.7', 'up', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '198.51.100.7', 'app/admin/login', self::NOW));
    }

    public function test_admin_restriction_hides_only_the_admin(): void
    {
        $state = $this->state(['admin' => ['restricted' => true, 'ips' => ['192.0.2.50']]]);

        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '198.51.100.7', 'app/admin', self::NOW));
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '198.51.100.7', 'app/admin/login', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '192.0.2.50', 'app/admin/login', self::NOW));

        // 頭が同じだけの別のURLと、サイトの側は、管理画面の制限を受けない
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '198.51.100.7', 'app/administrator', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '198.51.100.7', '/', self::NOW));
    }

    public function test_admin_addresses_do_not_open_the_restricted_site(): void
    {
        // サイトと管理画面は独立。管理画面の一覧にあっても、サイトの一覧に無ければメンテナンス中の画面
        $state = $this->state([
            'site' => ['restricted' => true, 'ips' => ['203.0.113.10']],
            'admin' => ['restricted' => true, 'ips' => ['192.0.2.50']],
        ]);

        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, '192.0.2.50', '/', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '192.0.2.50', 'app/admin/login', self::NOW));

        // 管理画面が使うアップロードしたファイルは、メンテナンス中も通す
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '192.0.2.50', 'uploads/tmp/abcdefghijkl.png', self::NOW));
    }

    public function test_wordpress_paths_follow_their_own_rules(): void
    {
        $state = $this->state([
            'site' => ['restricted' => true, 'ips' => ['203.0.113.10']],
            'admin' => ['restricted' => true, 'ips' => ['192.0.2.50']],
            'blocks' => [['203.0.113.66', null]],
            'wordpress' => [
                'admin' => ['wp-admin', 'wp-admin/*', 'wp-login.php'],
                'open' => ['wp-admin/admin-ajax.php', 'wp-cron.php'],
                'hidden' => ['xmlrpc.php'],
            ],
        ]);
        $visitor = '198.51.100.7';

        // 使わない入口は、誰にも404
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '192.0.2.50', 'xmlrpc.php', self::NOW));

        // 表の画面やサーバー自身が呼ぶものは、どの制限も掛けない。止めているIPだけは止める
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, $visitor, 'wp-admin/admin-ajax.php', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, $visitor, 'wp-cron.php', self::NOW));
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '203.0.113.66', 'wp-cron.php', self::NOW));

        // 管理画面とログインは、管理画面の制限だけ。サイトの許すIPでも、管理画面の外なら404
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, $visitor, 'wp-login.php', self::NOW));
        $this->assertSame(Gatekeeper::NOT_FOUND, Gatekeeper::decide($state, '203.0.113.10', 'wp-admin', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '192.0.2.50', 'wp-admin/post.php', self::NOW));

        // 記事とREST APIは、表のURLと同じくサイトの制限。メンテナンス中に記事を保存するには、サイトの一覧に書く
        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, $visitor, 'column/1', self::NOW));
        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, $visitor, 'wp-json/wp/v2/posts/1', self::NOW));
        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($state, '192.0.2.50', 'wp-json/wp/v2/posts/1', self::NOW));
        $this->assertSame(Gatekeeper::PASS, Gatekeeper::decide($state, '203.0.113.10', 'wp-json/wp/v2/posts/1', self::NOW));

        // WordPressを置かなければ、WordPressのURLもふつうのURL
        $plain = ['wordpress' => null] + $state;
        $this->assertSame(Gatekeeper::MAINTENANCE, Gatekeeper::decide($plain, $visitor, 'xmlrpc.php', self::NOW));
    }

    public function test_paths_are_read_like_laravel(): void
    {
        $this->assertSame('/', Gatekeeper::path('/'));
        $this->assertSame('/', Gatekeeper::path('/?p=1'));
        $this->assertSame('app/admin/login', Gatekeeper::path('/app/admin/login/?x=1'));
        $this->assertSame('お知らせ', Gatekeeper::path('/%E3%81%8A%E7%9F%A5%E3%82%89%E3%81%9B'));

        $this->assertTrue(Gatekeeper::matchesPath(['app/admin/*'], 'app/admin/staff/1'));
        $this->assertFalse(Gatekeeper::matchesPath(['app/admin/*'], 'app/admin'));
        $this->assertFalse(Gatekeeper::matchesPath(['up'], 'upload'));
    }

    public function test_urls_with_the_entry_name_are_found(): void
    {
        // 後ろにパスが付いたもの。符号で書いた名前と、スキームの付いた要求も当たる
        foreach (['/index.php/news', '/index%2ephp/news', '/index.php%2Fnews', '/index.php/news/?x=1', 'http://example.com/index.php/news'] as $uri) {
            $this->assertSame('/news', Gatekeeper::afterEntry($uri), $uri);
        }
        $this->assertSame('/app/admin/login', Gatekeeper::afterEntry('/index.php/app/admin/login'));
        $this->assertSame('/a:80', Gatekeeper::afterEntry('/index.php/a:80'));

        // 入口だけ
        foreach (['/index.php', '/index.php/', '/index.php?x=/news'] as $uri) {
            $this->assertSame('', Gatekeeper::afterEntry($uri), $uri);
        }

        // 入口の名前で始まらないもの。下のディレクトリの.phpと、クエリの中の名前は当たらない
        foreach (['/', '/news', '/index.phpx/news', '/inquiry/index.php', '/inquiry/index.php/x', '/news?x=/index.php/app'] as $uri) {
            $this->assertNull(Gatekeeper::afterEntry($uri), $uri);
        }
    }

    public function test_forwarded_address_is_read_only_from_trusted_proxies(): void
    {
        // 信頼するプロキシが無ければ、ヘッダーは見ない
        $this->assertSame('203.0.113.5', Gatekeeper::clientIp([], '203.0.113.5', '1.2.3.4'));

        // 信頼するプロキシから届けば、右から見て、信頼するプロキシでない最初のIPアドレス
        $this->assertSame('198.51.100.7', Gatekeeper::clientIp(['10.0.0.5'], '10.0.0.5', '1.2.3.4, 198.51.100.7'));
        $this->assertSame('198.51.100.7', Gatekeeper::clientIp(['10.0.0.0/8'], '10.0.0.5', '198.51.100.7, 10.0.0.9'));

        // 信頼しない相手から届いたヘッダーは見ない
        $this->assertSame('192.0.2.1', Gatekeeper::clientIp(['10.0.0.5'], '192.0.2.1', '198.51.100.7'));
    }

    public function test_https_is_read_from_the_server_or_trusted_proxies(): void
    {
        // 直接HTTPSで届いたとき
        $this->assertTrue(Gatekeeper::isSecure([], ['REMOTE_ADDR' => '203.0.113.5', 'HTTPS' => 'on']));
        $this->assertFalse(Gatekeeper::isSecure([], ['REMOTE_ADDR' => '203.0.113.5', 'HTTPS' => 'off']));
        $this->assertFalse(Gatekeeper::isSecure([], ['REMOTE_ADDR' => '203.0.113.5']));

        // 信頼するプロキシから届けば、X-Forwarded-Protoの最初の値で決める
        $this->assertTrue(Gatekeeper::isSecure(['10.0.0.5'], ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https']));
        $this->assertFalse(Gatekeeper::isSecure(['10.0.0.0/8'], ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'http, https', 'HTTPS' => 'on']));
        $this->assertTrue(Gatekeeper::isSecure(['REMOTE_ADDR'], ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https']));

        // 信頼しない相手から届いたヘッダーは見ない
        $this->assertFalse(Gatekeeper::isSecure(['10.0.0.5'], ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_PROTO' => 'https']));
    }
}
